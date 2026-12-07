package main

import (
	"bufio"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

// The owner, 7 Dec 2026: "i can't see the creatives when i click, before it was okay, but now mostly pages are just
// loading". Every open tab of the app held one /api/events stream for good, and the launcher opens a new tab on every
// start. A browser opens at most 6 connections to 127.0.0.1:<port>, so with six tabs open every screen's request
// (Portfolio, Campaigns, Creatives …) queued in the browser behind the streams and never left: an endless spinner,
// although the engine answered each one in < 5 ms. Now only the newest maxStreams tabs keep a stream; an older one is
// told "superseded" (with a long retry, so an old page does not reconnect and push the newest out again) and let go.
// MUTATION: drop the kick loop in events() → the first stream stays open, never sees "superseded", and this is red.
func TestOnlyTheNewestTabsKeepAStream(t *testing.T) {
	ac, _ := testApp(t)
	s := testServer(ac)
	s.shutdown = make(chan struct{})
	s.idle = time.Hour
	srv := httptest.NewServer(s)
	defer srv.Close()
	defer close(s.shutdown)
	s.addr = strings.TrimPrefix(srv.URL, "http://")
	open := func() (*http.Response, *bufio.Reader) {
		req, _ := http.NewRequest("GET", srv.URL+"/api/events?t=t", nil)
		resp, err := http.DefaultClient.Do(req)
		if err != nil || resp.StatusCode != 200 {
			t.Fatalf("stream: %v %v", err, resp)
		}
		rd := bufio.NewReader(resp.Body)
		if l, _ := rd.ReadString('\n'); !strings.HasPrefix(l, "retry:") {
			t.Fatalf("first line %q", l)
		}
		return resp, rd
	}
	var tabs []*http.Response
	var first *bufio.Reader
	for i := 0; i < 3; i++ { // three tabs: the 3rd pushes the 1st out
		resp, rd := open()
		defer resp.Body.Close()
		tabs = append(tabs, resp)
		if i == 0 {
			first = rd
		}
	}
	got := make(chan string, 1)
	go func() { b, _ := io.ReadAll(first); got <- string(b) }() // ends only when the engine lets the stream go
	select {
	case b := <-got:
		if !strings.Contains(b, "retry: 3600000\nevent: superseded") {
			t.Fatalf("the oldest tab was let go without being told: %q", b)
		}
	case <-time.After(3 * time.Second):
		t.Fatal("the oldest tab still holds its stream with three tabs open: the browser's 6 connections fill up and every screen spins")
	}
	s.mu.Lock()
	n := len(s.streams)
	s.mu.Unlock()
	if n != maxStreams {
		t.Fatalf("%d streams open, want %d", n, maxStreams)
	}
	// a stream that ends by itself leaves the list (no leak, no kick of a gone stream)
	tabs[2].Body.Close()
	for i := 0; i < 100; i++ {
		s.mu.Lock()
		n = len(s.streams)
		s.mu.Unlock()
		if n == 1 {
			return
		}
		time.Sleep(20 * time.Millisecond)
	}
	t.Fatalf("closed stream still listed: %d", n)
}
