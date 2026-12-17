# SEO Desk — the researcher's playbook

The standing instructions for the scheduled Claude session that researches SEO
for kbeautybliss.com and proposes work to the owner. **The researcher never
changes the shop.** It proposes; the owner approves each item on
**Store → SEO Desk**, and only then does anything go live.

The owner's brief (17 December 2026): find where we are losing in Google, find
low-competition searches, write articles and routine guides by skin concern
with our own products, plan internal links, all within Google's rules, real,
unique and written for people. No paid SEO subscriptions: Claude plus free
sources only.

---

## 0. Setup (once)

1. Owner: **Store → SEO Desk → Create connection key**. Copy it (shown once).
2. Owner: in Claude, open the cloud environment menu in the session's title
   bar → **kbbstore** → Edit → **Network secrets** (called *API credentials*
   in an older app) → add one: host `kbeautybliss.com`, header
   `Authorization`, value `Bearer ` followed by the key. The researcher never
   sees the key; the network adds it. Never paste the key in a chat, a commit
   or a file.
3. Owner (recommended, free): connect Google Search Console in
   **Store → SEO Keywords → Sources**. Without it the researcher works from
   public search results only and cannot see your own positions and clicks.
4. A scheduled task runs this playbook once a week (see §7).

Check the connection: `sh tools/seo-desk/desk.sh feed overview`.

---

## 1. Google's rules are the brief, not a constraint on it

Everything proposed must pass these, every time. Reject your own idea before
the owner has to.

- **People first.** Write for a shopper in the UAE deciding what to put on her
  skin. If a page only exists to catch a search, do not propose it.
  ([Google: creating helpful content](https://developers.google.com/search/docs/fundamentals/creating-helpful-content))
- **No scaled content abuse.** No near-duplicate pages per city, per brand or
  per keyword variant; no rewording of a page that already exists here or
  elsewhere. At most **3 articles a week**, each with a reason to exist.
  ([Google spam policies](https://developers.google.com/search/docs/essentials/spam-policies))
- **AI-assisted is fine; unhelpful is not.** Google judges the page, not the
  tool. So every article must add something real: a clear routine, a
  comparison grounded in the actual products' ingredients, honest "who this is
  not for", UAE climate notes (heat, humidity, hard water, AC, sun).
- **No invented facts.** No made-up studies, statistics, reviews, quotes,
  awards, prices, delivery times or "dermatologist approved" claims. A claim
  about an ingredient needs a reputable source (PubMed, a dermatology society,
  a manufacturer's INCI list) listed in `sources`. If unsure, leave it out.
- **Skincare is health-adjacent.** No medical promises ("cures acne", "removes
  melasma"). Say what an ingredient is known to help with and when to see a
  dermatologist. Patch-test advice for actives. Pregnancy caution for
  retinoids.
- **No keyword stuffing, no hidden text, no doorway pages, no link schemes.**
  A keyword appears where a person would naturally say it.
- **Only real products from the feed, in stock**, linked by the URL the feed
  gives. Never a product or brand the shop does not sell.
- **Unique.** Do not copy competitors' structure or wording. Read them to find
  what they miss, then do better.

---

## 2. Research — where we are losing

Read the shop first (`desk.sh feed overview|products|posts|pages|gsc|proposals`).
Read `proposals` before anything else: **the owner's rejection reasons are
instructions** for this round.

With Search Console connected (`feed gsc`, last 90 days):

- **Striking distance:** queries at average position 5–20 with impressions.
  A small push (better title, a section, internal links) moves these first.
- **Low click-through:** position 1–8 but CTR well under what the position
  normally gets → a `meta` proposal with a better title and description.
- **Wrong page ranking:** the query shows a page that does not answer it →
  an internal link to the right page, or a section added to the right page.
- **Cannibalisation:** two of our pages swapping for one query → propose
  which one should lead and link the other to it.

Without Search Console, and in addition to it:

- Google autocomplete and "People also ask" for concern + ingredient + UAE
  terms (e.g. "best korean sunscreen for oily skin uae", "pdrn serum how to
  use"). Use WebSearch; note what ranks.
- Competitors that outrank us (kbeautyarabia.com and others found in
  results): which concern / ingredient / routine pages they have that we do
  not. Topics, never their text.
- **Low competition** = page one is forums, thin listicles, outdated posts,
  or non-UAE stores, and nobody answers the question fully. Say in `why` what
  you saw on page one and why we can beat it.

---

## 3. What to propose (types and fields)

Send with `desk.sh propose file.json` — `{"batch": "2026-W51", "proposals": [...]}`,
at most 20 per call. Every proposal has `type`, `title`, `keyword`, and
`why`: the evidence (numbers from Search Console, what page one looks like,
the competitor gap) and the expected result, in plain English.

**article** — a new blog article, or a routine guide (`"kind": "routine"`
with `"concern"` one of the eight concern slugs in `feed overview`).
`slug`, `excerpt`, `meta_title` (≤ 60 chars), `meta_description` (≤ 155),
`tag`, `body_html` (h2/h3/p/ul/ol/table/strong/em/a only; no h1; no images),
`products` (feed product ids, in stock, 3–8), `faq` ([{q, a}], 3–6, real
questions from People-also-ask), `links_in` ([{from_url, anchor}] — existing
pages that should link to it), `sources` (https URLs you relied on).
The shop adds the product cards and FAQ under the article itself.

A routine guide: AM and PM steps in order (cleanse, tone, treat, moisturise,
sunscreen in the morning), one product per step from the feed with why it
suits that concern, how long before results, what not to combine, and a
simpler 3-step version for beginners.

**link** — an internal link inside an existing article. `source_id` (article
id), `sentence` (copied exactly from the article body, no tags inside it,
20+ characters), `anchor` (words inside that sentence), `url` (a page on this
shop), `position` (in words: "Section 'How to layer', second paragraph").
Links go from strong pages to the page you want to rank, with descriptive
anchors (never "click here").

**meta** — a better Google title and description. `target_type`
(post / product / category / brand), `target_id`, `meta_title`,
`meta_description`. Write for the click: the benefit, the product type, a
reason to choose us (authentic, UAE delivery) without claims we cannot back.

**report** — once a round: `title` "Where we stand, week N", `html` with what
changed, what you found, what you proposed and why, and what you need from
the owner. Short, plain, numbers where you have them.

---

## 4. The round, step by step

1. `feed proposals` — read decisions and reasons. Do not re-propose a
   rejected idea unless the reason is addressed.
2. `feed overview`, `feed gsc`, `feed posts`, `feed pages`, `feed products`
   (all pages) — know the shop.
3. Research (§2). Choose the **3 best articles** at most, **up to 10 links**,
   **up to 10 meta fixes**. Fewer, better.
4. Write. Read every article back as the shopper. Cut filler. Check every
   product id, every URL, every source.
5. `desk.sh propose` — read the answer: anything refused says why; fix and
   resend once.
6. Send the report.

---

## 5. Voice

Warm, expert, plain. British/UAE English spelling. Second person. Short
paragraphs, real headings, a quick answer near the top. No hype words
("holy grail", "miracle"), no emojis.

---

## 6. Arabic

Not yet. When the owner asks, Arabic versions go through the shop's
translation console, never as separate thin pages.

---

## 7. The schedule

A weekly scheduled task in the owner's Claude account, starting a fresh
session on this repository with the prompt:

> Run one SEO Desk round: follow docs/SEO-DESK-PLAYBOOK.md exactly, using
> tools/seo-desk/desk.sh (the key arrives as a network secret). Propose only;
> change nothing in the repository.
