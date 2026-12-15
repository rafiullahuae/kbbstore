# Prices Updates: the Mac runner for Noon and Amazon

Noon and Amazon refuse requests from servers (Noon answers 502 to the cloud; Amazon shows its bot check), so the
shop reads **Chemist Warehouse and Aster itself** and a small program on your Mac reads **Noon and Amazon**, in your
own Google Chrome, in a window placed off-screen. Your Mac stays usable while it runs: nothing pops up and nothing
takes the keyboard. It sends what it saw to the shop over a signed channel, and the shop decides who counts as the
seller (Noon: only "Sold by noon"; Amazon: only Amazon.ae or Esthetica).

## How it finds a product's page

Each run starts by asking the shop which watched products have **no Noon or Amazon page yet**, then searches those
sites for them (brand + name) and sends back what the results page listed. The **shop** picks the match: the link
must be the site's own product page and `App\Services\PriceWatch\Matcher` must accept its title -- the same rule
the server uses for Chemist Warehouse and Aster: same brand, same kind of product (eye patch is not a mask), same
area (eye / lip / body / hair ...), same size in ml, g or pieces (from our name, or the description's "Size:" line),
same numbers and codes (No.9, shade 21), not a set, refill or mini unless ours is, and every meaningful name word on
both sides. A match is saved as **"Suggested match"** with the site's own title under it -- never used as the buy
price, never compared or emailed, until you confirm it in Prices Updates -> Supplier prices. **Wrong match** removes
it, drops what was read from it, and that page is never suggested for that product again. A product searched with no match is searched again after
6 days. Amazon is opened at its home page first (a cold deep link gets its "Sorry" page); Noon reloads itself once
after the first load, and the runner waits for that.

## 1. Install (once)

Needs Google Chrome and Node.js 20 or newer (`brew install node`).

```bash
mkdir -p ~/kbb-price-runner && cd ~/kbb-price-runner
# copy tools/price-runner/runner.mjs, package.json and ae.kbeautybliss.price-runner.plist here
npm install
```

## 2. The key

Admin → **Prices Updates → Settings → Noon and Amazon: the Mac runner → Make the key** (owner only). It is shown
once. Then:

```bash
mkdir -p ~/.kbb-price-runner
cat > ~/.kbb-price-runner/config.json <<'JSON'
{ "shop": "https://kbeautybliss.com", "key": "PASTE-THE-64-CHARACTER-KEY" }
JSON
chmod 600 ~/.kbb-price-runner/config.json
```

The runner refuses to start if that file can be read by other users. Making a new key in the admin stops the old
one at once; paste the new one here.

## 3. Try it

```bash
cd ~/kbb-price-runner && node runner.mjs
```

The first time, Chrome may ask about location or cookies on Noon / Amazon. Run it once with the window visible to
answer them: change `--window-position=-2400,-2400` in runner.mjs to `0,0`, run, answer, change it back. The
profile is kept in `~/.kbb-price-runner/profile`, so it only asks once.

## 4. Start on the website runs the Mac too (launchd)

Edit `ae.kbeautybliss.price-runner.plist`: replace `/Users/YOU` with your home folder, and the node path with the
output of `which node`. Then:

```bash
cp ae.kbeautybliss.price-runner.plist ~/Library/LaunchAgents/
launchctl load ~/Library/LaunchAgents/ae.kbeautybliss.price-runner.plist
```

Every minute launchd runs `runner.mjs --if-wanted`, which asks the shop (`POST /price-runner/v1/wanted`, signed)
whether there is work and exits at once if not -- no window, no log line. The shop says yes after **Start check**
in the admin or the owner app, after its own schedule (Monday and Thursday 07:30 by default; the switch in
Prices Updates -> Settings turns it off for the Mac too), and after "check the new products now". So the Mac
starts within a minute of Start. `caffeinate -i` keeps it from idling to sleep during a run, and only then. A Mac
that is shut or offline picks the request up when it is next open (a request older than 48 hours is dropped; the
next schedule asks again). The admin shows "your Mac, last seen ..." under the progress bar. A lock file
(`~/.kbb-price-runner/run.lock`) keeps two runs off one Chrome profile. Log: `~/.kbb-price-runner/runner.log`.
To stop: `launchctl unload` the same file.

## Security

- Every request is HMAC-SHA256 signed over timestamp, nonce, the action and the body; the shop refuses a request
  older than 5 minutes, a nonce it has seen, a body over 256 KB, or any field it does not expect.
- The key is stored encrypted on the server and never shown again; only the owner can make one.
- The shop re-checks every link's host and re-decides the seller rule from the seller's name; nothing the Mac says
  about eligibility is accepted.
