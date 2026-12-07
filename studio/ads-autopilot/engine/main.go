// KBB Ads Autopilot engine: the owner's local server for running kbeautybliss.com's Meta ads.
//
//   - listens on 127.0.0.1 only, on a FIXED port (41927; a random free one only when that is busy), so the page keeps
//     one origin, and opens the default browser (Chrome when present on a Mac)
//   - per-launch token: the page reads it from /api/info (same-origin only) and sends it as X-KAA on every call
//   - data in ~/KBB Ads Autopilot Data (outside the app folder: an update never touches it); keys in the Keychain
//   - stops itself when the last browser tab closes (the /api/events SSE stream is the heartbeat) or on /api/stop
//   - on open: connects to Meta, Claude and the shop, catches up, then cycles while open (scheduler.go)
//
// Go standard library only (CGO_ENABLED=0): no third-party module anywhere in engine/.
package main

import (
	"bytes"
	"context"
	"crypto/rand"
	"crypto/subtle"
	"encoding/hex"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"image"
	"image/color"
	"image/png"
	"io"
	"log"
	"mime"
	"net"
	"net/http"
	"os"
	"os/exec"
	"os/signal"
	"path"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"sync"
	"sync/atomic"
	"syscall"
	"time"

	"kaa/metamock"
	"kaa/model"
	"kaa/secrets"
	"kaa/store"
)

const appName = "KBB Ads Autopilot"

// version is stamped from the VERSION file by build.sh (-ldflags "-X main.version=…"); the app folder's VERSION file
// is the one place the version lives.
var version = "dev"

// apiLevel goes up whenever the app needs an endpoint an older engine lacks; the page refuses to run on an older one.
// 1 (20 Nov 2026): the first engine. 2 (20 Nov 2026): Settings → Updates — resumable upload, patches, the install
// job streamed step by step, the health check and automatic roll back (update_flow.go).
const apiLevel = 2

// buildTag: an optional label stamped into a test build (-ldflags "-X main.buildTag=…"); empty in a release. The
// release engine is NOT stamped with the version (build.sh): the version is the app folder's VERSION file, so an
// engine whose Go code did not change is byte-identical from one version to the next and a patch need not carry it.
var buildTag = ""

const preferredPort = 41927

type server struct {
	root       string // the app folder (holds app/, engine/, VERSION)
	data       string
	token      string
	addr       string
	app        *App
	schedOn    atomic.Bool // the scheduler runs (not -no-scheduler): the page may ask for a warm-up
	mu         sync.Mutex
	clients    int
	subs       map[chan []byte]bool
	streams    []*sseStream // the open SSE streams, oldest first (maxStreams)
	idleT      *time.Timer
	idle       time.Duration
	shutdown   chan struct{}
	stopOnce   sync.Once
	exe        string
	noBrowser  bool
	noRestart  bool
	updMu      sync.Mutex
	updPend    *updPending
	updBusy    bool
	upMu       sync.Mutex    // the resumable upload's files
	health     *updHealth    // after an update: this engine's own health check
	healthGate chan struct{} // closed once the autopilot may run (at once, or after the health check)
	sched      *scheduler
}

func main() {
	exe, _ := os.Executable()
	home, _ := os.UserHomeDir()
	dir := flag.String("dir", filepath.Dir(filepath.Dir(exe)), "the app folder (holds app/, engine/, VERSION)")
	dataDir := flag.String("data", filepath.Join(home, "KBB Ads Autopilot Data"), "the owner's data folder, outside the app folder")
	port := flag.Int("port", preferredPort, "port (a random free one when busy; 0 = random)")
	noBrowser := flag.Bool("no-browser", false, "do not open a browser")
	idle := flag.Duration("idle", 20*time.Second, "stop this long after the last tab closes")
	afterUpdate := flag.Bool("after-update", false, "set by the engine itself when it restarts into a new version")
	mock := flag.Bool("mock", false, "TESTS ONLY: run against an in-process fake Meta, fake Claude and fake shop feed (never the real ones)")
	noSched := flag.Bool("no-scheduler", false, "TESTS ONLY: no automatic sync / cycles")
	mcpMode := flag.Bool("mcp", false, "run as the Claude desktop connector (MCP over stdin/stdout) for the running engine")
	flag.Parse()
	if v := appVersionAt(*dir); v != "" && version == "dev" {
		version = v
	}
	if *mcpMode { // Claude desktop starts this; it talks to the engine the owner opened (mcp.go)
		os.Exit(runMCP(*dataDir, os.Stdin, os.Stdout))
	}

	root, err := filepath.Abs(*dir)
	if err != nil {
		log.Fatal(err)
	}
	if r, err := filepath.EvalSymlinks(root); err == nil {
		root = r
	}
	data, _ := filepath.Abs(*dataDir)
	if err := os.MkdirAll(data, 0o700); err != nil {
		log.Fatalf("data folder %s: %v", data, err)
	}
	if r, err := filepath.EvalSymlinks(data); err == nil {
		data = r
	}
	if data == root || strings.HasPrefix(data, root+string(os.PathSeparator)) {
		log.Fatalf("the data folder %s is inside the app folder, where an update would replace it", data)
	}
	s := &server{root: root, data: data, token: randHex(16), subs: map[chan []byte]bool{}, idle: *idle, shutdown: make(chan struct{}), noBrowser: *noBrowser, healthGate: make(chan struct{})}
	if p, err := filepath.EvalSymlinks(exe); err == nil && exe != "" {
		s.exe = p
	}
	s.recoverInterrupted()
	if v := appVersionAt(root); v != "" && version == "dev" {
		version = v
	}

	st, err := store.Open(data)
	if err != nil {
		log.Fatalf("data folder: %v", err)
	}
	s.app = newApp(st, time.Now, s.publish)
	if *mock {
		if _, err := setupMock(s.app); err != nil {
			log.Fatal(err)
		}
	}
	s.app.wire()

	ln, err := net.Listen("tcp", "127.0.0.1:"+strconv.Itoa(*port))
	if err != nil && *port != 0 {
		log.Printf("port %d is busy (another %s still open?): using a free one for this session", *port, appName)
		ln, err = net.Listen("tcp", "127.0.0.1:0")
	}
	if err != nil {
		log.Fatalf("listen: %v", err)
	}
	s.addr = ln.Addr().String()
	s.writeEngineFile()
	s.idleT = time.AfterFunc(5*time.Minute, s.stop) // nobody connected within 5 minutes: stop
	srv := &http.Server{Handler: s, ReadHeaderTimeout: 20 * time.Second}
	go func() {
		if err := srv.Serve(ln); err != nil && !errors.Is(err, http.ErrServerClosed) {
			log.Fatal(err)
		}
	}()
	u := "http://" + s.addr + "/app/"
	fmt.Printf("%s %s running at %s\n", appName, version, u)
	s.startHealth() // after an update: the new engine checks itself before its autopilot runs (update_flow.go)
	fmt.Printf("Your settings, history and creatives are kept in %s (keys in the %s).\n", data, map[string]string{"keychain": "macOS Keychain", "file": "data folder, 0600"}[s.app.sec.Kind()])
	fmt.Println("Keep this window open while it works. Close the browser tab to stop it; Meta's own rules keep the ads safe while it is closed.")
	if !*noBrowser && !*afterUpdate {
		openBrowser(u)
	}
	s.sched = newScheduler(s.app)
	go func() {
		ctx, cancel := context.WithTimeout(context.Background(), 2*time.Minute)
		defer cancel()
		s.app.connectAll(ctx)
		if *mock {
			mockLink(s.app)
		}
		<-s.healthGate
		if !*noSched {
			s.schedOn.Store(true)
			s.sched.start(s.shutdown)
			s.app.startExchange(s.shutdown) // cloud creation: every 15 min while open (exchange_wire.go)
		}
		// Claude Code on this Mac (claudecode.go): creation, not the autopilot's schedule; a -mock engine only ever
		// runs the CLI named by KAA_CLAUDE_BIN
		s.app.startClaudeCode(newCCRunner(s.app, s.exe, s.data, s.tabs), s.shutdown)
	}()

	sig := make(chan os.Signal, 1)
	signal.Notify(sig, os.Interrupt, syscall.SIGTERM)
	select {
	case <-sig:
	case <-s.shutdown:
	}
	ctx, cancel := context.WithTimeout(context.Background(), 3*time.Second)
	defer cancel()
	s.mu.Lock()
	for ch := range s.subs {
		close(ch)
		delete(s.subs, ch)
	}
	s.mu.Unlock()
	_ = srv.Shutdown(ctx)
	_ = st.Close()
	fmt.Printf("%s stopped.\n", appName)
}

// setupMock: the -mock flag. Fake Meta + fake Claude + fake feed in this process, a throwaway token, a seeded owner
// campaign the app must never touch. The data folder is whatever -data says (the checks use a temp folder).
func setupMock(a *App) (*metamock.Server, error) {
	m := metamock.New("EAAMOCKTOKEN0000000000000000", "act_1000000001")
	m.AppID, m.AppSecret = "1234567890123", "mockappsecret0000"
	m.Seed()
	a.pagesFromFeed.Store(true) // never read the real shop's pages in test mode
	// several ad accounts, so the account switch runs on the real engine: each has its own owner campaign
	for _, x := range MockAccounts[1:] {
		m.AddAccount(x[0], x[1])
		m.SeedFor(x[0], "Owner – "+x[1], 3000)
	}
	// one clock for the engine and the fake Meta; /api/test/clock moves both (the checks skip days)
	a.now = mockNow
	m.Now = mockNow
	mu, err := m.Start()
	if err != nil {
		return nil, err
	}
	aux := &metamock.Aux{Key: "sk-ant-mock-0000000000"}
	au, err := aux.Start()
	if err != nil {
		return nil, err
	}
	a.testMetaBase, a.testClaudeBase, a.testFeedURL = mu, au, au+"/feed.xml"
	aux.Now = mockNow
	// The throwaway keys go to the data folder's file, NEVER the Keychain: a Keychain item is service + name, shared by
	// every data folder, so a -mock run on the owner's Mac (any check script) would write EAAMOCK… over his real Meta
	// token and Claude key -- his keys "vanish" with no trace. The brain's generator keys follow (KAA_SECRETS_FILE).
	_ = os.Setenv("KAA_SECRETS_FILE", "1")
	if a.sec == nil || a.sec.Kind() != "file" {
		a.sec = secrets.NewFile(a.st.Dir, a.st.AddSecret)
	}
	if err := a.sec.Set("meta_token", m.Token); err != nil {
		return nil, err
	}
	if err := a.sec.Set("anthropic_key", aux.Key); err != nil {
		return nil, err
	}
	if os.Getenv("KAA_MOCK_SHOP_API") == "1" { // opt-in: units sold per product from a fake shop API (the occasion-slot checks)
		a.testShopBase = au + "/autopilot-api/v1"
		if err := a.sec.Set("shop_token", metamock.ShopKey); err != nil {
			return nil, err
		}
	}
	a.cfg.Selected = m.Account
	_ = a.st.Save("config", a.cfg)
	log.Printf("TEST MODE: Meta → %s, Claude + feed → %s (never the real services)", mu, au)
	mockURL, mockClaudeURL, mockServer = mu, au, m
	return m, nil
}

var mockServer *metamock.Server

var mockURL, mockClaudeURL string

// MockAccounts: the -mock portfolio (id, name). The first is the linked, automated one.
var MockAccounts = [][2]string{{"act_1000000001", "K-Beauty Bliss UAE"}, {"act_1000000002", "KBB Wholesale"}, {"act_1000000003", "KBB Saudi test"}}

var mockOffset atomic.Int64 // -mock only: how far the clock has been moved (ns)

var mockPhoto = sync.OnceValue(func() []byte { // -mock: a plain product-photo stand-in (a pink bottle on cream), 800×800
	const n = 800
	im := image.NewNRGBA(image.Rect(0, 0, n, n))
	for y := 0; y < n; y++ {
		for x := 0; x < n; x++ {
			c := color.NRGBA{250, 244, 240, 255}
			dx := float64(x - n/2)
			switch {
			case y > 300 && y < 700 && dx*dx < 150*150:
				c = color.NRGBA{233, 170, 190, 255} // the bottle
			case y > 220 && y <= 300 && dx*dx < 60*60:
				c = color.NRGBA{60, 52, 58, 255} // its cap
			}
			im.SetNRGBA(x, y, c)
		}
	}
	var b bytes.Buffer
	_ = png.Encode(&b, im)
	return b.Bytes()
})

func mockNow() time.Time { return time.Now().Add(time.Duration(mockOffset.Load())) }

func (s *server) stop() { s.stopOnce.Do(func() { close(s.shutdown) }) }

func randHex(n int) string {
	b := make([]byte, n)
	if _, err := rand.Read(b); err != nil {
		panic(err)
	}
	return hex.EncodeToString(b)
}

func openBrowser(u string) {
	var cmd *exec.Cmd
	switch runtime.GOOS {
	case "darwin":
		if _, err := os.Stat("/Applications/Google Chrome.app"); err == nil {
			cmd = exec.Command("open", "-a", "Google Chrome", u)
		} else {
			cmd = exec.Command("open", u)
		}
	default:
		cmd = exec.Command("xdg-open", u)
	}
	_ = cmd.Start()
}

// ── routing ──

func (s *server) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	h := w.Header()
	h.Set("X-Content-Type-Options", "nosniff")
	h.Set("Referrer-Policy", "no-referrer")
	h.Set("X-Frame-Options", "DENY")
	h.Set("Cross-Origin-Opener-Policy", "same-origin")
	h.Set("Cross-Origin-Resource-Policy", "same-origin")
	// DNS-rebinding guard: only our own address may be named
	if r.Host != s.addr && r.Host != strings.Replace(s.addr, "127.0.0.1", "localhost", 1) {
		jsonErr(w, http.StatusForbidden, "wrong host")
		return
	}
	// a page on another site may not drive this server, even with a guessed token
	if o := r.Header.Get("Origin"); o != "" && o != "http://"+r.Host {
		jsonErr(w, http.StatusForbidden, "cross-origin request refused")
		return
	}
	if sf := r.Header.Get("Sec-Fetch-Site"); sf == "cross-site" || sf == "same-site" {
		jsonErr(w, http.StatusForbidden, "cross-site request refused")
		return
	}
	p := r.URL.Path
	switch {
	case p == "/" || p == "/app":
		http.Redirect(w, r, "/app/", http.StatusFound)
	case p == "/api/info":
		writeJSON(w, map[string]any{"app": appName, "version": version, "folderVersion": appVersionAt(s.root), "apiLevel": apiLevel, "build": buildTag, "token": s.token, "dataDir": s.data})
	case strings.HasPrefix(p, "/api/"):
		if !s.authed(r) {
			jsonErr(w, http.StatusUnauthorized, "missing or wrong token")
			return
		}
		s.api(w, r, p)
	case r.Method == http.MethodGet || r.Method == http.MethodHead:
		s.static(w, r, strings.TrimPrefix(p, "/"))
	default:
		jsonErr(w, http.StatusMethodNotAllowed, "method not allowed")
	}
}

func (s *server) authed(r *http.Request) bool {
	t := r.Header.Get("X-KAA")
	if t == "" && r.URL.Path == "/api/events" {
		t = r.URL.Query().Get("t")
	}
	return subtle.ConstantTimeCompare([]byte(t), []byte(s.token)) == 1
}

func jsonErr(w http.ResponseWriter, code int, msg string) {
	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("Cache-Control", "no-store")
	w.WriteHeader(code)
	_ = json.NewEncoder(w).Encode(map[string]string{"error": msg})
}

func writeJSON(w http.ResponseWriter, v any) {
	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("Cache-Control", "no-store")
	_ = json.NewEncoder(w).Encode(v)
}

const placeholder = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KBB Ads Autopilot</title>
<style>:root{color-scheme:light dark}body{font:16px/1.5 system-ui,sans-serif;margin:0;padding:48px 16px;background:Canvas;color:CanvasText}main{max-width:640px;margin:auto}</style></head>
<body><main><h1>KBB Ads Autopilot</h1><p>The engine is running. The app's screens (app/index.html) are not in this folder yet.</p></main></body></html>`

// static serves app/ (no listing, no dotfiles, no traversal) with a strict Content-Security-Policy.
// 'wasm-unsafe-eval' lets the page compile WebAssembly (the local product cut-out model, app/js/creative/cutout.js);
// it does NOT allow eval() or inline scripts.
func (s *server) static(w http.ResponseWriter, r *http.Request, rel string) {
	w.Header().Set("Content-Security-Policy", "default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'wasm-unsafe-eval'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'")
	clean := path.Clean("/" + rel)
	if !strings.HasPrefix(clean, "/app") {
		jsonErr(w, 404, "not found")
		return
	}
	if strings.HasSuffix(rel, "/") || clean == "/app" {
		clean += "/index.html"
	}
	for _, seg := range strings.Split(clean, "/") {
		if strings.HasPrefix(seg, ".") {
			jsonErr(w, 404, "not found")
			return
		}
	}
	abs := filepath.Join(s.root, filepath.FromSlash(clean))
	real, err := filepath.EvalSymlinks(abs)
	if err != nil {
		if clean == "/app/index.html" {
			w.Header().Set("Content-Type", "text/html; charset=utf-8")
			_, _ = io.WriteString(w, placeholder)
			return
		}
		jsonErr(w, 404, "not found")
		return
	}
	appRoot, _ := filepath.EvalSymlinks(filepath.Join(s.root, "app"))
	if appRoot == "" || !strings.HasPrefix(real, appRoot+string(os.PathSeparator)) {
		jsonErr(w, 404, "not found")
		return
	}
	st, err := os.Stat(real)
	if err != nil || st.IsDir() {
		jsonErr(w, 404, "not found")
		return
	}
	if ct := mime.TypeByExtension(filepath.Ext(real)); ct != "" {
		w.Header().Set("Content-Type", ct)
	}
	if strings.HasSuffix(real, ".js") || strings.HasSuffix(real, ".mjs") {
		w.Header().Set("Content-Type", "text/javascript; charset=utf-8")
	}
	w.Header().Set("Cache-Control", "no-cache")
	f, err := os.Open(real)
	if err != nil {
		jsonErr(w, 404, "not found")
		return
	}
	defer f.Close()
	http.ServeContent(w, r, "", st.ModTime(), f)
}

// ── events: live pushes + heartbeat. The engine stops `idle` after the last stream closes. ──

func (s *server) publish(name string, v any) {
	b, _ := json.Marshal(v)
	msg := []byte("event: " + name + "\ndata: " + string(b) + "\n\n")
	s.mu.Lock()
	for ch := range s.subs {
		select {
		case ch <- msg:
		default:
		}
	}
	s.mu.Unlock()
}

// maxStreams: how many tabs keep a live stream at once. A browser opens at most 6 connections to one host (HTTP/1.1)
// and every open tab's stream holds one for as long as the tab is open. The owner, 7 Dec 2026: "i can't see the
// creatives when i click ... now mostly pages are just loading" -- the launcher opens a new tab on every start (five
// updates in a week), the old tabs stayed open, and once six streams were open every screen's request queued in the
// browser behind them and never left: an endless spinner on Portfolio, Campaigns, Creatives … while Overview still
// showed what it had. The engine was not slow (every screen answers in < 5 ms during a slow 293 s cycle); the
// browser never sent the request.
const maxStreams = 2

// sseStream: one open /api/events stream; kick is closed when a newer tab takes its place.
type sseStream struct{ kick chan struct{} }

func (s *server) events(w http.ResponseWriter, r *http.Request) {
	fl, ok := w.(http.Flusher)
	if !ok {
		jsonErr(w, 500, "no streaming")
		return
	}
	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-store")
	ch := make(chan []byte, 64)
	me := &sseStream{kick: make(chan struct{})}
	s.mu.Lock()
	s.subs[ch] = true
	s.clients++
	if s.idleT != nil {
		s.idleT.Stop()
	}
	// the newest tab gets the live stream; the oldest beyond maxStreams are told so and let go (see maxStreams)
	s.streams = append(s.streams, me)
	for len(s.streams) > maxStreams {
		close(s.streams[0].kick)
		s.streams = s.streams[1:]
	}
	s.mu.Unlock()
	defer func() {
		s.mu.Lock()
		for i, x := range s.streams {
			if x == me {
				s.streams = append(s.streams[:i:i], s.streams[i+1:]...)
				break
			}
		}
		delete(s.subs, ch)
		s.clients--
		if s.clients <= 0 {
			s.idleT = time.AfterFunc(s.idle, s.stop)
		}
		s.mu.Unlock()
	}()
	_, _ = io.WriteString(w, "retry: 2000\nevent: hello\ndata: {}\n\n")
	fl.Flush()
	s.resendRenders(ch) // render jobs are kept until done: a reconnected tab picks them up
	tick := time.NewTicker(15 * time.Second)
	defer tick.Stop()
	for {
		select {
		case <-r.Context().Done():
			return
		case <-s.shutdown:
			return
		case <-me.kick: // a newer tab took the stream. retry: an old page (no "superseded" handler) waits an hour
			// before it tries again; this app's page reconnects the moment it is shown again (main.js)
			_, _ = io.WriteString(w, "retry: 3600000\nevent: superseded\ndata: {}\n\n")
			fl.Flush()
			return
		case msg, ok := <-ch:
			if !ok {
				return
			}
			_, _ = w.Write(msg)
			fl.Flush()
		case <-tick.C:
			_, _ = io.WriteString(w, "event: heartbeat\ndata: {}\n\n")
			fl.Flush()
		}
	}
}

// MockLinks: the fake assets of the -mock account (metamock seeds them).
var MockLinks = model.AccountLinks{PageID: "200000000001", InstagramUserID: "500000000001", PixelID: "300000000001", CatalogID: "400000000001", WhatsAppNumber: "+971500000000"}

// mockLink: -mock only: the fake account is automated and linked, like an owner who finished the setup.
func mockLink(a *App) {
	ac, err := a.Acct(mockServer.Account)
	if err != nil {
		log.Printf("mock: %v", err)
		return
	}
	ac.mu.Lock()
	ac.settings.Automated, ac.settings.Links = true, MockLinks
	ac.mu.Unlock()
	ac.saveSettings()
}
