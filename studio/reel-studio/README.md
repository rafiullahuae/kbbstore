# KBB Studio

Your reels editor. It runs on your Mac and works offline. The only time it goes on the internet is the one-time
download of its speech models, and only after you press **Allow**.

## 1. Put it on your Mac

Unzip **KBB Studio v<version>.zip** (the version is also shown in ⚙ Configure) and move the **KBB Studio** folder anywhere you like (Documents is fine). Everything the
studio makes stays inside this folder.

## 2. Open it the first time

1. Open the **KBB Studio** folder.
2. **Right-click** (or Control-click) **Start KBB Studio.command** → **Open** → **Open**.
   macOS asks this once because the studio does not come from the App Store. After that a normal double-click works.
   *On macOS 15 (Sequoia) and newer*, if it only offers "Done": open **System Settings → Privacy & Security**, scroll
   down to *"Start KBB Studio.command" was blocked*, press **Open Anyway**, then double-click it again.
3. A small Terminal window opens and the studio opens in your browser.
   **Use Google Chrome** (fastest captions and export, opens iPhone videos). Safari 17 or newer also works.
4. Keep the Terminal window open while you work. Close the studio's browser tab (or press **⏻ Stop**, top right)
   and it stops by itself a few seconds later.

## 3. The first-run setup (once)

The very first time, the studio shows a **Setup** screen with the speech models it needs for captions
(about 0.9 GB) and your free disk space. Press **Allow and download**. You can watch the progress, pause and
resume; a dropped connection carries on where it stopped, even after a restart, and every file is checked before it
is used. When it says **All set**, press **Open KBB Studio**.

The models are saved in the `models` folder inside KBB Studio and are never downloaded again. **Later** skips the
setup for today; **⚙ Models** on the home screen opens it again. A few more models are listed as *Optional* — they
are for features coming in the next update, so you can leave them unticked for now.

## 4. Making a reel

* **Home screen:** pick the company (top left), then drop a video on **Drop a video here** — it opens in the editor.
* **Do it for me** (the bar above the video): **💬 Auto captions** · **✨ Auto reel** · **✂️ Remove silences** ·
  **🎵 Add music** · **🎨 Suggest style** · **💥 Auto effects**. Every one of them is a single step you can undo
  with **⌘Z**.
* **Captions:** the **💬 Captions** tab on the right shows the transcript. Click a word to jump there, double-click it
  to correct it. **⚙ Settings** (top of the panel): *Fast* or *Accurate*, the language (Auto, English, Arabic, Hindi,
  Urdu), **Music & sound tags** (*Hide* — the default —, *Show ♪ icon*, *Keep as text*; captions also go quiet while
  only music plays) and **Words to spell right** (your brand, product, country and visa words; Whisper hears them
  first and near-misses are corrected). **🎨 Word style / Line style** under a selected word changes its text, size,
  colour, font, weight, highlight, emoji, animation and position (a dot marks it; **Reset to style** undoes it); drag a
  caption on the video to move that line (Shift-drag moves them all). **Script** shows the whole transcript as
  paragraphs — edit it there and the captions follow — with **Copy**, **TXT**, **SRT**, **VTT** (and bilingual) saved
  into the company's exports folder. **Style** has the template gallery: 60 templates, search, categories, ★ favourites.
* **Left panel:** **Music** and **SFX** (press ▶ to listen, drag a row onto the timeline or press **+**),
  **Templates** (recipes for the open company: **Use** sets the style for this reel, **Make reel** cuts one now; for
  Planet Careers, first the 13 **Planet Careers video templates**: hover to watch, **Apply** puts the whole package —
  titles, captions, name tag, cards, transitions, end card — over your video; click any piece to edit its words in
  English and Arabic, flags, dates, list items and colours; then **Corner flags** — six waving-flag styles in any corner
  or all four, Europe or any of the 33 countries, for the whole reel — and **End screens** — six designs for the last
  4–5 s with your website, QR code, phone, WhatsApp, email, Instagram and button, an empty line hidden),
  **Stickers** (Planet Careers also gets flags, maps and country stickers for 33 countries), **Text**.
* **Cutting and moving on the timeline:** **S** or **⌘B** splits at the playhead; **🔪 Blade** (**B**) cuts the clip you
  click at that frame (Shift-click: every track). Mark a range with **I** / **O** or **Shift-drag on the ruler**, then
  **Delete** removes it and the gap closes (**Alt+Delete** keeps the gap). Deleting a piece of the main video track closes
  its gap too (Alt keeps it). **⛓ Join** (**⌘J**) puts pieces of the same clip back together; **Alt-drag an edge** is a
  ripple trim. Drag anything left/right and between tracks: dropping clips between clips on the main track inserts them
  (Alt overwrites), dropping above the top track makes a new overlay track (picture-in-picture), a transition lands on the
  nearest cut. It snaps to the playhead, clip edges, markers, caption lines and beats (hold **⌘** to drag free); **,** and
  **.** move the selection one frame (Shift: ten). **🔊 Unlink** gives a clip's own sound its own item. Captions, text,
  stickers, theme elements, sound effects and transitions follow every cut and move; music, b-roll and markers stay put.
* **⏩ Speed, slow motion, reverse, freeze:** select a clip → **Inspector → Speed**: ¼× to 3× (or the *Custom* slider),
  **Speed ramp** presets (*Slow-mo hit*, *Speed-up*, *Ramp in*, *Ramp out*, *Bullet time*, *Montage*) and a curve you
  can shape — drag a point, double-click to add or remove one; the clip's length follows the curve. **Slow-mo**: *Frame
  blend* (smooth while you watch and in the export) or *Optical flow* (export only). **⏪ Reverse**, **❄ Freeze frame**
  (holds the frame under the playhead for 1–5 s), **Keep pitch** (natural voice at any speed) and **Mute sound while
  ramping**. The same on the timeline: **right-click a clip → Speed**, and **Shift-drag a clip's edge** to stretch it
  instead of trimming. Captions, stickers, theme elements and transitions on the clip stay on the same moment of the
  footage; the clips after it move up or along. iPhone slo-mo (120/240 fps) shows every real frame when slowed.
  4K footage is decoded on the Mac's hardware decoder; where a machine has none and the monitor cannot keep up, the
  monitor alone switches to a half- or quarter-size copy of the frames (the export always uses every full-size frame).
* **🎙 Enhance voice** (in **Do it for me**, and **🔊 Audio → ✨ Enhance voice**): background noise (fans, air-con,
  traffic, wind, music beds), mains hum (50/60 Hz, found by itself), room echo, voice EQ, de-ess, compression and
  −14 LUFS social loudness with a true-peak limiter at −1 dBTP. **Strength** goes from *Light* (noise −14 dB) to
  *Strong* (all of it, plus a voice gate); **Listen: A · Before / B · After** compares in the preview; **Advanced**
  switches each stage. Rendered once offline: the preview plays exactly what the export carries, at any speed.
  **🎵 Duck music under speech** dips the music while someone talks (Enhance voice does it for new music).
* **✨ Enhance video** (in **Do it for me**, and **Inspector → 🎚 Adjust** for the selected clip): measures each clip and
  fixes exposure and white balance, lifts dark footage, removes grain, sharpens and keeps skin tones natural — each
  part has its own switch. Below it: **Light** (exposure, brightness, contrast, highlights, shadows, whites, blacks),
  **Colour** (temperature, tint, saturation, vibrance) and **Detail** (sharpness, clarity, denoise, vignette), for
  *This clip* or *All clips*; double-click a slider (or ↺) to zero it. **◧ Before / after** splits the preview — drag
  the divider. **Upscale low-res clip on export** enlarges small clips with a sharp Lanczos filter.
* **🧍 Remove background** (in **Do it for me**, **Inspector → 🎚 Adjust**, and **🎨 Look → Background**): cuts out
  **🧍 Person** (offline, no download), **📦 Main subject** (a product, a jar, any object — a small 4.6 MB model,
  U²-Net-p, Apache-2.0, asked for once) or **🟩 Green screen** (key colour measured from the clip, green spill taken
  off). Behind it: *Blur*, *Colour*, *Brand gradient*, *Picture*, **Another clip** (any video from the media bin, put
  muted and looped on the track under it), *Flag*, *Landmark* or **None (transparent)** — the person floats over
  whatever is on the tracks below (b-roll, a photo, a theme scene); with nothing below, a *Background* track is made
  under it to drop one on. **Inspector → 🧍 Background** changes it for the selected clip in one click: **Edges**
  (*Feather*, *Shrink / grow*, *Smoothness* = steadier from frame to frame, *Light wrap* = the new background's light
  on the edge), **Placement** (*Full frame*, *Left*, *Centre*, *Right*, *Size*; or drag it on the video), and **Export
  with transparency**: **⬇ Cut-out video** (WebM with alpha, for the Ad Studio, Premiere, After Effects, Canva),
  **⬇ PNG sequence** (a zip), **⬇ This frame (PNG)**, **⬇ Whole reel (WebM)** — saved in the company's exports folder.
* **🔤 Text behind the host** (**✨ Themes → ⚡ One click → 🔤 Text behind me**, or **Place elements → Text behind the
  host**): a huge word (EUROPE, or a carousel of countries, with an optional "JOBS IN" line above) behind you, you cut
  out in front of it. Its own editor opens **beside the video** (it never covers the frame; drag it by its title bar,
  it remembers where you put it) with four tabs: **🔤 Words**, **🎨 Look**, **🙂 Position** (and the in / out motion),
  **✂ Cut-out** (person or main subject, edges, and whether you have been found yet). Every change shows on the video
  straight away; **▶ Play preview** loops the element while you adjust it; **✓ Apply** (⌘↵) keeps it all as one ⌘Z
  step, **Cancel** (Esc) puts it back exactly as it was. Open it again with a double-click on the words (on the video
  or the timeline) or **Inspector → ✎ Edit text behind…**.
* **⬇ Export** (top right) makes an MP4 (1080×1920 for reels; 720p to 4K; 30 or 60 fps; quality up to *Max*; also 1:1,
  4:5 or 16:9 if you tick them).

* **⏱ Sync (word-perfect captions):** after **Auto captions** every word is moved to the exact moment it is said
  (a speech model finds each word in the sound, then its start snaps to where the voice begins it) — one undo step,
  automatic. The tab has **Sync words to the voice** (run it again any time), **Caption timing** (all captions ± ms),
  **Show words early** (a few ms of lead), and **Word timing**: the sound around the playhead with every word on it —
  drag a word, or its edges. Captions keep their timing through trims, splits, speed changes, silence removal and
  re-ordering (a word whose part of the recording is cut waits off the timeline and comes back if you undo or extend).
* **🎞 Cutaways (show something while talking):** mark a range — **I** and **O** keys, drag on the **🎞 Cutaways** strip
  under the ruler, or click a word then Shift-click another in the tab — and choose **Image or video**, **New slide**,
  **Product**, **Country** or **Occupation**. Only the picture changes: the voice, music and captions stay as they are
  (a video cutaway's own sound is muted unless you raise **Its own sound**). Fit: **Fill** (slow push-in), **Fit + blur**,
  **Bubble** (you in a round corner bubble), **Split**; transitions in/out. A slide has a theme, headline, bullet points,
  price, offer, icon, logo, background and a text animation. Cutaways follow the clip under them through every edit and
  go with it on a ripple delete. **✨ Suggest from what I say** proposes cutaways where you name a product, a price, a
  country or a job — tick the ones you want.

### Make it go viral (the 🔥 Viral tab)

One press each, and **⌘Z** takes any of them back in one step. Pressing one again replaces what it made before.

* **🪝 Hook builder** — writes 10 opening lines from what you say (English or Arabic, for beauty or visas), puts the
  best one on screen for the first 2 seconds with a zoom on the face and a sound hit, and fixes a black or blurred
  first frame. **⏩ Flash-forward** plays the best moment first ("wait for it…"), then the reel from the top.
* **🎣 Add a hook** — a video hook (snap zoom, freeze-frame + record scratch, whip-in, reveal, before → after flash,
  object toss, face close-up, speed ramp, shake, light leak) with a matching sound (stamp, boarding chime, ASMR taps,
  spray, shutter, riser …), landing on the music's first beat. Press again for the next pair. All 21 sounds are in
  the tab with ▶ to listen and **+** to add one at the playhead.
* **📈 Retention** — scores every second; red stretches show under the timeline ruler. **Fix all dead zones** adds
  jump cuts, punch-ins, text pops and stickers there.
* **⚡ Tighten** — cuts the breaths and gaps between words (never inside a word, with tiny fades so nothing clicks).
* **🔍 Smart zooms** on the words you stress · **Face in upper third** for 16:9 → 9:16.
* **📱 Safe zones** — shows where Instagram, TikTok, YouTube Shorts or Snapchat put their buttons and moves captions,
  text and stickers out of the way. The Export window warns you if anything is still under them.
* **🔁 Loop ending** — the last moment blends into the first frame so the reel replays seamlessly.
* **📣 CTA** — "Comment VISA", link in bio, save/share, DM, WhatsApp or call, in your colours, English or Arabic.
* **🔢 Chapters & steps** — a progress bar and "STEP 2/4" for list videos.
* **🅰️ A/B variations** — three versions with different openers, saved as three MP4s.
* **🛡️ Claim safety** — flags "guaranteed visa", "100 % approval", "cures acne", "no side effects", whitening … and
  offers safer wording (a guide, not legal advice).

### Translate captions (🌐 Translate, in the 💬 Captions tab)

One click turns the captions into another language, on your Mac, offline: **English ⇄ Arabic, Urdu, Hindi**, and
also French, German, Spanish, Italian, Portuguese, Russian, Turkish, Chinese, Tagalog, Bengali, Malayalam, Tamil and
Persian (any of them to any other). The captions' own language is picked up automatically (**From: Auto**).

1. **💬 Captions → 🌐 Translate**, pick the language (**To**) and how it goes on the video:
   * **Replace captions** — the video shows the translation instead of the original;
   * **Bilingual (both)** — original and translation together (a bilingual style is chosen for you);
   * **Add as a second track** — the translation on its own caption track at the top, the original stays below.
2. Press **🌐 Translate**. The first time for a language the studio asks once to download its translation model
   (**⬇ Get Arabic** etc. does the same ahead of time: about 0.6 GB for the shared model plus 0.1–0.25 GB per language, saved in `models/`).
3. The review list shows every sentence **side by side: original | translation**. Lines worth a second look are
   marked in orange (a name or number had to be put back, the back-translation reads differently, it repeats itself,
   it came out much shorter or longer). Click a translation to **edit** it (Enter keeps it), **↻** translates that line
   again, **✓** approves it, **✓ Approve all** clears the marks. Edits go straight into the captions.
4. **⌘Z** undoes the whole translation in one step; **↺ Restore original** puts the original captions back at any time
   (the translations stay listed and can be shown again: **Replace / Bilingual / 2nd track**).
5. **Export** (bottom of the list): TXT, SRT or VTT of the original or of any translated language, into
   `workspaces/<company>/exports/` (file names end in `-ar`, `-ur`, `-en` …).

Accuracy helpers, always on: brand and product names (your company's **Glossary & do-not-translate** list, seeded with
the KBB brands and Planet Careers' programme names; "Schengen" gets its standard spelling in each language), numbers,
prices, percentages, dates, codes, links and emoji stay **exactly** as written; whole sentences are translated (not
caption lines), then cut back into the original lines so the timing stays natural and word-by-word highlights still
move word by word; Arabic and Urdu read right to left, Urdu in Nastaliq (Noto Nastaliq Urdu), Hindi in Devanagari.
**✨ Best quality (Claude)** will use your Claude key once *Connect Claude* arrives (with Brief → Designs); until then it is
switched off and nothing goes online.

### Themes & hover previews (the ✨ Themes tab)

A theme dresses the whole reel in one click: moving elements over the picture (petals, flags, planes, sparkles,
confetti …), a short intro, an outro, a transition on every cut, a title in the theme's style and matching sounds.
There are 58: 33 countries, Europe, travel & study, work abroad, beauty (KBB), luxury, offers, seasonal (Ramadan,
Eid, New Year …), business, food, fitness and real estate.

1. **✨ Themes** (right column). The top row shows the **3 themes suggested for this reel**, picked from what is said
   in it and the company (a German study-visa video gets Germany and Europe; a KBB serum video gets petals).
   **Search** and the group buttons find the rest.
2. **Hover a tile** to see the theme moving; move away and it stops. **🎞 Preview on my clip** shows it on frames of
   your own video instead of the built-in sample. **Click** the tile to put it on the reel.
3. Before or after picking: **Intensity** (*Subtle*, *Normal*, *Bold*), **Colours** (*Theme* or your **Brand kit**),
   **🥁 Pulse on the beat** (add music first), **🙂 Keep off faces & captions**, and ticks for the intro, outro,
   transitions, title and sounds.
4. Once a theme is on, **Elements** lists each moving part: switch it off, or change its density, speed or colour.
   **🥁 Re-sync beats** after changing the music; **✕ Remove theme** takes it all off.

Good to know: picking another theme replaces the first; your own text, stickers and transitions are never touched.
The theme follows the reel: trim it, remove silences or move clips and it still runs to the very end, with the outro
on the last moment. Every step undoes with **⌘Z**.

**💊 Capsules carousel** (Themes → Place elements → *Capsules carousel*, ＋ or drag it onto the timeline, or tick
*Whole video*). Two rows of rounded pills that scroll for ever: jobs on top (a line icon + a name), countries below
(a flag + a name). Once placed it is selected and the **⚙ Inspector** shows its controls:

* **Capsules · theme** — 14 looks (website strip, glass, neon, gradient, flag-filled, stickers, big bold row, minimal
  text, dark luxury, pastel, ticker with a *NOW HIRING* tab, curved arc, 3D, icon badges). Hover a tile to see it
  play with your own capsules; click to switch (your capsules, sizes, position and own colours stay; ⌘Z undoes).
  **Apply theme to all (clear overrides)** drops your own colours. **Use company colours** draws every look in the
  company's colours. **Language**: English or عربي (right to left).
* **Capsules · rows** — per row: show/hide, direction, speed (px per second), and **Row colours** (fill, text, icon,
  border, shadow; ↺ goes back to the theme). The lists: type to rename, ✕ removes, drag ⋮⋮ to reorder.
  **＋ Jobs list** (100 occupations by sector, English + Arabic, each with its icon), **＋ Countries & continents**
  (Europe, Asia, Middle East, North and South America, Africa, Oceania: tick countries, *Select all* takes a whole
  continent, or the continent itself as one capsule), **＋ Custom** (any name, an icon or a flag). Click a capsule
  (Shift / ⌘ for several) to give it **its own colours**; a dot marks it, ↺ / **Reset to theme** undoes it.
* **Capsules · size & motion** — scale, height, text, icon, gap, corners, row spacing; **Smooth**, **Glide & rest** or
  **On the beat**; fade at the edges; Top / Middle / Bottom. Drag it on the video to move it; tilt and opacity are
  under *Position & size*. Every flag of every country is inside the studio (no internet needed).

**Hover previews everywhere.** The same hover-to-preview works on **Templates**, **Look** tiles and transitions,
**Create** formats, and **Music** and **SFX** (a few seconds play; sound stays off until you press **🔊**). Only one
preview plays at a time, and the keyboard works too: move to a tile with **Tab** and it plays.

## 5. Where your things are

Your own things live in **`KBB Studio Data`** in your home folder (Finder → Go → Home), **not** in the KBB Studio
folder. Updating is just replacing the KBB Studio folder with the new one: nothing to copy, and the models are never
downloaded again. The first start of a new version moves anything of yours still inside the KBB Studio folder into
`KBB Studio Data` by itself (it never overwrites what is already there), and picks up the models of an older KBB Studio
folder left in Downloads, Desktop, Documents or Applications. What moved is listed in `KBB Studio Data/migration.log`.
To back up everything, copy `KBB Studio Data`.

| In `KBB Studio Data` | What is in it |
|---|---|
| `workspaces/<company>/projects/` | your saved projects, one folder each (the videos you add are copied in). Projects save themselves. |
| `workspaces/<company>/exports/` | your finished MP4s |
| `workspaces/<company>/designs/` | saved designs, AI pictures (`images/`, each with its prompt and licence) and saved colour schemes |
| `adstudio/` | everything you make in **🎨 Ad Studio**: designs (`projects/`), your pictures (`images/`), companies, favourites, brand kits and drafts (`kv/`), video projects and their clips (`video/`) |
| `library/music/user/` | **your own music** — see below |
| `library/people/<occupation>/` | worker photos you saved from the 📷 Photos tab, each with a `.json` beside it (photographer, licence, source link) |
| `brands/<company>/` | the brand kit of any company you add |
| `settings/` | your Pexels / Unsplash / Claude keys and preferences (only your Mac user can read it; never put it in a shared folder) |
| `models/` | the AI models, downloaded once by the setup |

| In the KBB Studio folder (replaced by each update) | What is in it |
|---|---|
| `library/music/` | the starter music (27 tracks, made for the studio, free to use) |
| `library/sfx/` | sound effects (28, free to use) |
| `library/occupations/` | the 100 occupations (English / Arabic, uniforms, tools, search words) the Photos tab and the Ad Studio use |
| `brands/` | the built-in brand kits: KBB and Planet Careers |

`<company>` is `kbb`, `planet-careers`, or the short name of a company you added.

### Worker photos (the 📷 Photos tab)

For Work Abroad reels and ads: real photos of plumbers, nurses, drivers, chefs … from **Pexels** and **Unsplash** (free
for commercial use). Once: get your free keys (pexels.com/api and unsplash.com/developers → the *Access Key*), open
**📷 Photos → ⚙ Photo sources**, paste each, **Save**, **Test**. Then pick an occupation (or type), choose
**Pexels / Unsplash**, shape and region, **Search**. The studio asks before it goes online (*Allow once* or *for this
session*). **⬇ Save** puts the photo in `library/people/<occupation>/` with the photographer and licence; under
**Saved photos**, **+ Add to reel** puts it at the playhead and **⬇ For Ad Studio** saves a copy to use with
*Put a photo here…*. Keep the credit shown under each photo when you can.

## 6. Adding your own music

Copy your `.mp3`, `.m4a` or `.wav` files into **`library/music/user/`** (inside the KBB Studio folder). Open the
**Music** tab and they are listed with the starter tracks; the studio measures their tempo once so **Add music** and
**Auto reel** can cut on the beat. Use only music you have the rights to.

### Moving a reel to another company

In **Recent reels**, press **⇄** on a reel, pick the company and press **Move** (or **Copy there** to keep it in both).
Its clips and pictures go with it and it keeps its own look; the toast's **Open it there** opens it in the other company.
If that company already has a reel with the same id, nothing is moved and the window says so.

## 7. Adding a company

Top left, click the company name → **+ New company**. Give it a name and industry (for example *Restaurant / cafe*),
pick its colours and fonts, upload a logo if you have one, and write its contact line and end-card call to action.
Press **Create company**. It gets its own projects, exports and brand kit (saved in `brands/<company>/`), and the
recipes that fit its industry. **✎ Edit company** changes any of it later. Switching company is instant.

## 8. Create — the one-click content tools

The **🚀 Create** tab (right column, beside Captions) and the **Create** card on the home screen. Every button is one
step you can undo with **⌘Z**.

* **Viral captions** — 1–3 words at a time in the middle of the screen, the spoken word in your company colour,
  moved off faces and products, and product names, prices and countries popping up as their own items.
* **Auto b-roll** — fills the long talking stretches with a matching shot: your own clips and photos (put them in
  `workspaces/<company>/library/`; the studio looks at each picture once to know what is in it), KBB product shots,
  or the country's landmark for Planet Careers.
* **Proven formats** — before/after, "3 products for…", GRWM, texture close-up, dupe or worth it; visa approved,
  documents in 30 s, myth vs fact, country A vs B, cost breakdown, student testimonial, day in the life. Each builds
  the whole timeline; drop a clip on a slot (or pick it from the list) to fill it.
* **Series kit** — "Visa Tip #12": opener, episode badge and the same look on every episode; the number counts up.
* **Cover** — picks the best frame, adds a bold title, checks it still reads small on your grid, saves a 9:16 cover
  and a 3:4 grid cover (PNG) in `exports/`.
* **Post copy** — caption, search keywords, 5 hashtags and comment prompts in English and Arabic, written on your
  Mac (install the optional *Writing* model in ⚙ Models for the best text; without it a built-in writer is used).
* **Every shape** — the same edit as 9:16, 4:5, 1:1 and 16:9, re-laid out, exported in one go.
* **Long video → shorts** — a 10–30 min webinar becomes 8–12 shorts of 20–60 s, each its own reel with a hook,
  captions and your call to action; **Export all** saves them.
* **Teleprompter & record** — your script scrolls over the camera; record as many takes as you like, the best one
  (energy, fewest "umm"s, eyes on the lens) is marked for you.
* **Trending-sound cue sheet** — tap or type the tempo of the sound you will add in Instagram/TikTok (or let the
  studio measure it), and the cuts move onto its beats; a cue sheet and a click guide track are saved in `exports/`.

## 9. 🎨 Ad Studio (the full ad editor: your templates and saved ads)

The **🎨 Ad Studio** tile on the home screen (or **🎨 Ad Studio** in the top bar) opens the same Ad Studio you used as a
file — KBB, National Day, Planet Careers and Work Abroad templates, companies, multi-select, groups and layers, Video
mode, the ✂ cut-out — now inside KBB Studio. **◀ KBB Studio** (top left) goes back to the video editor. It opens on the
company picked in KBB Studio, and a company you switch to there is the one KBB Studio shows next.

Everything it saves goes to `KBB Studio Data/adstudio`, so your ads survive updates, a cleared browser or a different
browser. **Backup everything (.json)** (Export tab) puts all of it in one file whenever you want a copy.

**Bringing your ads over from the old Ad Studio file (once):**
1. Open the old **ad-studio.html** the way you always did (double-click it). A pink bar says *"Ad Studio now lives
   inside KBB Studio"* — press **Backup everything** there (or Export tab → **Backup everything (.json)**). A file
   `KBB-Ad-Studio-backup-<date>.json` lands in your Downloads. *Use the same browser you made your ads in.*
2. Start KBB Studio → **🎨 Ad Studio** → press **Import backup…** in the pink bar (or Export tab → **Import backup…**)
   and choose that file (or just drop it on the page).
3. It says *"Backup imported: N new design(s)"*. All designs, pictures, companies (with favourites and brand kits),
   unsaved drafts and video projects are there. Importing the same file again adds nothing twice.

**Ad Studio or Brief → Designs?** Ad Studio is the full editor with your templates and saved ads. Brief → Designs makes
quick ads from a sentence, and has the TV-style and family templates.

## 10. Brief → Designs (ad pictures from your own words)

On the home screen, **🖼 Brief → Designs**: type what you want, in English or Arabic, the way you would tell a designer —
*"National Day: 30% off Anua and BoJ, story and post, luxury"*, *"Work abroad: welders wanted for Poland, apply on
WhatsApp"* — and press **✨ Make designs**.

* **What I understood** shows how the studio read it: the occasion, the offer, the brands and products (from the KBB
  catalogue — a brand without a product photo yet is named in the words and flagged), the country, intake and jobs for
  Planet Careers, audience, tone, languages, sizes and the button. It reads briefs offline; the optional *Writing* model
  (⚙ Configure → Models) and **Smart brief (Claude)** help with long, free-form briefs, and the offline reader checks
  whatever they say (no invented discounts, products or promises).
* You get **6–8 different designs** (spotlight, editorial frame, split, big number, offer badge, floating card, arch,
  tiles, poster, diagonal band) in your company's colours, fonts and logo, in **story 1080×1920, post 1080×1350 and
  square 1080×1080**, with English and Arabic lines. Every one passes the design rules in every size: text contrast
  4.5:1 or more (measured on the real pixels), nothing in the Instagram/TikTok button areas, no text smaller than 24 px,
  no overlaps, products never cropped, one clear headline and one button.
* **Click a design** to edit it: click anything to select it, drag to move, drag the yellow corner to resize, change the
  words, size, font, colours (scheme colours or any colour), swap a product or a picture, change the colour scheme or the
  artwork. The rules are re-checked as you go. **⌘Z** undoes. **💾 Save** keeps it in `workspaces/<company>/designs/`.
* **⬇ Export**: PNG or JPG, **Full HD** or **4K**, this size or every size → `workspaces/<company>/exports/designs/`.
* **🎬 Make a matching reel** starts a reel with the same brief, the matching recipe and this design saved as a picture.
* **Visuals** (right): **🖼 AI pictures** — backgrounds, scenes and worker photos made **on your Mac** by an open picture
  model (install *Pictures (AI)*, about 1 GB, once): pick an idea or type your own, 2–6 pictures per click, **Lock seed**
  to get the same picture again, click one to use it (it is enlarged ×2 and saved with its prompt in
  `workspaces/<company>/designs/images/`). The words of the ad are never drawn into a picture, and product photos are
  always the real ones. **🎨 Colours** — schemes made for this brief (your kit, the occasion, the mood, the country's
  flag), all contrast-checked; ★ saves one to the company. **✳ Icons** — 1,539 open icons, picked by meaning, in line /
  duotone / badge styles. **✦ Artwork** — gradients, mesh, ribbons, confetti, light, patterns, frames, always in your
  colours.
* In the reel editor, the **🖼 Designs** tab lists your saved designs; **+ Add to reel** puts one at the playhead.

## 11. ⚙ Configure (one page for everything you enter)

**⚙ Configure** (top bar, on the home screen and in the editor): **Companies** (edit kit: logo, colours, fonts) ·
**Contact & social** (website, phone, WhatsApp, email, Instagram, TikTok …, the button wording in English and Arabic) ·
**Connect Claude** · **Photo sources** (your Pexels and Unsplash keys) · **Models** (installed / available with sizes,
download, remove) · **Folders & storage** (sizes, *Open in Finder*) · **Languages** (caption language, translation
targets, ad copy languages) · **Updates** · **About**.

**Updates (from 1.3 on).** No more replacing the folder: **⚙ Configure → ⬆ Updates → Install update…** (or drop the
**KBB Studio v….zip** on that box). Before anything changes the studio checks every file of the zip against the
fingerprint packed with it and shows a card: your version → the new one, *What's new*, the size, and **Install**. It
installs, restarts itself in the same Terminal window and the page reloads and says *Updated to version …*. Your
companies, reels, models and keys are never touched. A changed or damaged zip, an older version or one with a part
missing is refused and nothing changes. The version you had is kept: **↩ Roll back to …** puts it back exactly. If
the new version ever cannot start at all, the Terminal window offers to go back: type **B** and press Return.
Updates come only from a zip you choose; the studio never looks for updates online.

**Connect Claude (optional).** Without it everything works offline. With it: *Smart brief* and *Best quality*
translation. Paste your key (console.anthropic.com → API keys), **Save**, **Test**. The key is kept by the studio in
`settings/` (only your Mac user can read it), never in a project, a design, an export or a log; the page shows only its
last four characters. The studio asks once per session before anything goes to Claude, and then sends **only the brief
text and the catalogue names** (or the caption lines to translate). **Disconnect** deletes the key. Default model: Claude
Sonnet 5.5 (Opus 5.5 and Haiku 5.5 can be picked).

## Keyboard

Space play/pause · J K L back/stop/forward · S split · Delete remove · Shift+Delete ripple delete ·
⌘Z / ⇧⌘Z undo/redo · ⌘C ⌘V ⌘D copy/paste/duplicate · ⌘G / ⇧⌘G group/ungroup · M marker ·
← → one frame · + − timeline zoom · I / O mark a cutaway range · ⌘E export · ? all shortcuts.

## If something goes wrong

* **"KBB Studio needs its engine"** in the browser: the Terminal window was closed. Double-click
  **Start KBB Studio.command** again.
* **The download stopped:** press **↻ Retry** in the setup; it carries on where it stopped.
* **Not enough space:** the setup says how much to free before it starts.

---

## For developers

* `engine/` — Go 1.24, no dependencies (`engine/build.sh` builds `kbbstudio-mac-arm64`, `kbbstudio-mac-amd64` and a
  Linux one for tests; `go test ./engine`). 127.0.0.1 only, port 41917 (random only when it is busy, so the page keeps one origin), COOP/COEP;
  the owner's data in `-data` (`~/KBB Studio Data`, `engine/data.go`); the file API is locked to the two folders; `/models/` is served read-only without the session token (workers); `/net/*` and the model installer only
  after the app's Allow, only to huggingface.co, its redirects only to `*.hf.co` / `*.huggingface.co`.
* `app/` — vanilla ES modules, no build step. `app/core/` is the contract; `app/editor/` the editor;
  `app/captions/` (R2) and `app/auto/` (R3) register through `app/core/modules.js` and `core/render.js`.
* `models/manifest.json` — the ONE list of model files (built by `tools/make-model-manifest.py` from Hugging Face
  tree listings). The engine installs from it; `app/captions/models.js` loads from the same `models/<repo>/` paths.
* `vendor/` — pinned third-party code with licences: transformers.js 3.8.1 + onnxruntime-web, MediaPipe tasks-vision
  0.10.21 + BlazeFace, mp4-muxer 5.2.2, mp4box.js 0.5.2, caption fonts (OFL). `library/LICENSES.md` lists the rest.
* `app/viral/` — the Viral engine (hooks, retention, tightening, safe zones, loop, CTA, chapters, A/B, claims); sound hooks
  in `library/sfx/hooks/` from `tools/v-sfx.cjs`; checked end to end by `tools/v-media.cjs` + `tools/v-check.cjs`.
* `tools/` — `int-media.cjs` + `int-check.cjs` (end-to-end), `check-r1.cjs`, `check-models.cjs [--real]`,
  `r2-check.cjs`, `r3-check.cjs`, `c-media.cjs` + `c-fetch-models.cjs` + `c-check.cjs` (content / Create tab),
  `package-mac.sh` (→ `dist/KBB Studio v<APP_VERSION>.zip`, models excluded).
  `r2-check.cjs`, `k-check.cjs` + `k-editor.cjs` (captions round), `r3-check.cjs`, `package-mac.sh` (→ `dist/KBB Studio v<APP_VERSION>.zip`, models excluded).
* `app/designs/` — Brief → Designs: `lib/brief.js` (rule reader + `validateSpec`), `llm.js` (local Qwen / Claude),
  `lib/copy.js`, `lib/palette.js`, `layouts.js` (10 families, the Ad Studio's family idea ported to canvas px),
  `render.js` (one canvas renderer for thumbnails, editor, rules and export), `rules.js` (the scorer), `generate.js`,
  `art.js`, `icons.js` (vendored Lucide), `imagegen/` (SDXS worker, prompts, picture check), `screen.js`, `editor.js`.
  Checked by `tools/d-check.cjs` (+ `d-claude-mock.cjs`, `d-briefs.mjs`; `d-gen-probe.cjs` / `d-imagegen-probe.cjs` for
  contact sheets and the model alone).
* Updates — `engine/update.go` (`/api/update`, `/upload`, `/cancel`, `/install`, `/rollback`) + `app/settings/updates.js`
  (Configure → Updates). The package is the `package-mac.sh` zip with `KBB Studio/update.json` (version, `minVersion`,
  notes from the `## <version>` block of `tools/release-notes.txt`, size + sha256 per file, `signature` reserved; written
  by `tools/make-update-manifest.py`). Checked before anything changes; staged in `.update/` inside the app folder;
  swapped by renames with a journal (undone on failure, and on the next start after a crash); `.update/previous` is the
  one-level Roll back; the engine re-execs itself (`-after-update`). The launcher offers the previous version when the
  new engine cannot start. Integrity only, no signature yet (no safe place for a key). Checked by `go test` and
  `tools/update-check.cjs`.
* Planet Careers video templates — `app/pctpl/` (`draw.js`: the one `pc.el` layer and its kinds, drawn in the approved
  preview's frame units so the preview and the export agree; `templates.js`: the 13 templates as data and
  `buildTemplate()` (timing scaled to the reel, end card after the last clip); `index.js`: apply / remove (one undo
  step, own "Template" lanes, the Q&A podcast split), the inspector section, hover specs). Listed in
  `editor/bin.js` → Templates. Checked by `tools/pct-check.cjs` (`PCT_QUICK=1` exports one template instead of 13).
  `flags.js` (v1.5.0): Corner flags (`cflag`: the preview's cloth renderer, strips on a travelling wave, drawn per frame
  by the same `pc.el` layer, so the export waves too) and End screens (`endscr`), one item each on its own lane
  (`pcg: 'flags' | 'ends'`), independent of the video template. Checked by `tools/flag-check.cjs` (`FLG_QUICK=1`).
* Moving a reel — `engine/move.go` (`/api/projects/move`) + `moveDialog` in `app/editor/home.js`; `tools/move-check.cjs`.
* `app/settings/` — ⚙ Configure (`configure.js`) and the Claude client (`claude.js`: `claudeStatus()`, `claudeRun({task})`
  for other modules; tasks `test`, `brief`, `translate`). The engine side is `engine/settings.go`: the key in
  `settings/claude.json` (0600), calls only to `https://api.anthropic.com/v1/messages` after the per-session grant,
  `anthropic-version: 2026-10-21`, structured JSON output, refusal fallback on Sonnet/Opus 5.5.
* `app/captions/translate/` — caption translation (Translate tab). `pipeline.js` (sentences from caption words →
  plain translation → masked retry for lost names/numbers (`glossary.js`: glossary, keep-exactly spans, `{n}` placeholders)
  → re-split into the ORIGINAL lines by length with no dangling prepositions/postpositions → word times spread inside each
  line → quality flags: back-translation chrF per direction, names, numbers, codes, length, loops, script), `service.js`
  (ROUTES per pair, "best of two" for EN→AR, install through the engine, one-click flow), `commands.js` (one undoable
  command each; `captions.tr` keeps the original), `panel.js` (side-by-side review, exports per language), `worker.js` +
  `client.js` (transformers.js, models only from `models/`), `metrics.js` (chrF / BLEU, equal to sacreBLEU to 0.001),
  `testset.js` (60 ad sentences, EN/AR/UR/HI references), `claude.js` (Best quality → `app/settings/claude.js`).
  Render hooks in `captions/render.js`: Urdu in Noto Nastaliq Urdu, `item.capTrack` draws a translated second track.

  **How the models were chosen** (`tools/t-eval.cjs`, headless Chromium with the studio's own runtime, WASM int8; chrF,
  60 sentences — 30 KBB, 30 Planet Careers — through the studio pipeline; `tools/out/t/eval-table.md`):

  | direction | M2M-100 418M (MIT) | OPUS-MT pair (CC-BY-4.0) | chosen |
  |---|---|---|---|
  | EN→AR | 54.5 (BLEU 28.7) | 55.6 `opus-mt-en-ar` | **both + pick by back-translation: 58.0** |
  | AR→EN | **64.0** (BLEU 43.3) | 63.3 `opus-mt-ar-en` | M2M-100 |
  | EN→UR | **48.2** (BLEU 22.4) | 33.9 `opus-mt-en-mul` | M2M-100 |
  | UR→EN | **48.7** (BLEU 25.7) | 41.4 `opus-mt-mul-en` | M2M-100 |
  | EN→HI | **51.5** (BLEU 29.2) | 41.5 `opus-mt-en-hi` | M2M-100 |
  | HI→EN | **70.3** (BLEU 46.8) | 53.8 `opus-mt-hi-en` | M2M-100 |

  Not chosen: **NLLB** (CC-BY-NC, excluded); **MADLAD-400 3B** int8 (Apache-2.0) cannot load in the browser — "failed to
  allocate a buffer of size 1870804464" (the decoder alone is 1.87 GB, WASM is 4 GB; `tools/t-madlad-probe.cjs`);
  **Qwen2.5-1.5B-Instruct** int8 (1.58 GB) crashes the WASM page while loading on this 15 GB test machine (WebGPU q4f16
  on a Mac may run it, not measurable here); **Qwen2.5-0.5B** as a translator: chrF 12.7, ignores the instruction
  (invents content, repeats itself), 51 s per sentence. "Best of two" was measured for every direction
  (`tools/t-select.cjs`): it helps only EN→AR (58.0 vs 55.6), elsewhere M2M-100 alone is better. Masking names and
  numbers up front cost fluency, so the pipeline translates plainly first and masks only sentences that lost something
  (`{1}` placeholders survive OPUS-MT best, `tools/t-mask-probe.cjs`). OPUS-MT `ar-en`, `hi-en`, `en-hi`, `mul-en` ship as
  fast independent back-translation checkers. Checks: `tools/t-check.cjs` (floors = measured score − ~3), models for it
  `bash tools/t-fetch-models.sh`. OPUS-MT models © Helsinki-NLP / University of Helsinki, CC-BY-4.0.
* The app name lives in `app/core/config.js` `APP_NAME` (and `appName` in `engine/main.go`, the launcher's file name).
