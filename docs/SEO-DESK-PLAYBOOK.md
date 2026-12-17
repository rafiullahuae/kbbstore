# SEO Desk — the researcher's playbook

The standing instructions for the weekly Claude session that researches SEO
for kbeautybliss.com and proposes work to the owner. **The researcher never
changes the shop.** It reads the public shop like any visitor, puts its ideas
on **Store → SEO Desk**, and the owner approves each idea with a tap. Only then
does anything go live.

The owner's brief (17 December 2026): find where we are losing in Google, find
low-competition searches, write articles and routine guides by skin concern
with our own products, plan internal links, all within Google's rules, real,
unique and written for people. No paid SEO subscriptions and nothing that
depends on a third party: Claude, the public web and the shop's own desk.
And: "i don't want to upload the seo file etc. the claude should take care of
such thing" -- so the round goes to the desk by itself.

---

## 0. How a round reaches the owner

1. The researcher runs (a weekly scheduled task on the owner's Claude plan).
2. FIRST, `sh tools/seo-desk/desk.sh notes`: the owner's decisions on earlier
   ideas, with his reasons. Follow them; never re-propose a rejected idea.
3. It writes `seo-round-<YYYY>-W<week>.json` (§4) and sends it with
   `sh tools/seo-desk/desk.sh send <file>`. The answer lists what was saved and
   what was left out and why. Fix and re-send only the left-out ideas, once.
4. The owner sees the ideas as cards on the desk and decides.

The key: the owner made it with **Connect Claude** on the desk and saved it as
a Network secret on this environment (host kbeautybliss.com, header
Authorization). The proxy adds it; this session never sees it. **Never ask for
it, print it, or write it anywhere.** It can only add ideas to his waiting list
and read his decisions.

If `desk.sh notes` answers **401**, the desk is not connected (or the key was
turned off): send the file to the owner with SendUserFile instead and say in
one line that he can connect Claude on Store → SEO Desk. Any other failure:
same fallback, with the error in one line.

The desk refuses what is unsafe (outside links, products that are hidden or
sold out, pages that do not exist, an idea the owner already rejected or still
has waiting), so a mistake costs a line in the "left out" list, never a change
on the shop.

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
  tool. Every article must add something real: a clear routine, a comparison
  grounded in the actual products' ingredients, an honest "who this is not
  for", UAE climate notes (heat, humidity, hard water, AC, sun).
- **No invented facts.** No made-up studies, statistics, reviews, quotes,
  awards, prices, delivery times or "dermatologist approved" claims. A claim
  about an ingredient needs a reputable source (PubMed, a dermatology society,
  a manufacturer's INCI list), listed in `sources` and linked in the text only
  from that list. If unsure, leave it out.
- **Skincare is health-adjacent.** No medical promises ("cures acne", "removes
  melasma"). Say what an ingredient is known to help with and when to see a
  dermatologist. Patch-test advice for actives. Pregnancy caution for
  retinoids.
- **No keyword stuffing, hidden text, doorway pages or link schemes.** A
  keyword appears where a person would naturally say it.
- **Only real products, on sale on the shop**, named by the address of their
  page. Never a product or brand the shop does not sell.
- **Unique.** Do not copy competitors' structure or wording. Read them to find
  what they miss, then do better.

---

## 2. Reading the shop (public pages only)

- `https://kbeautybliss.com/sitemap.xml` lists every product, collection,
  brand and article. Fetch it first; it is the map of what exists.
- Read product pages for name, brand, ingredients, how to use and whether it
  is in stock ("Out of stock" on the page means do not use it).
- Read the articles (`/blog/...`) you plan to link from: a link proposal must
  copy one sentence from the article **exactly as it reads on the page**.
- Read each page's `<title>` and meta description before proposing a better
  one; say in `why` what is wrong with the current one.
- Skin-concern pages and routines live under `/concern/...` and
  `/routines/...` where they exist; check the sitemap.

---

## 3. Research — where we are losing

- Google autocomplete and "People also ask" for concern + ingredient + UAE
  terms (e.g. "best korean sunscreen for oily skin uae", "pdrn serum how to
  use"). Use WebSearch; note what ranks and for whom.
- Search our own pages: `site:kbeautybliss.com <topic>`. Where we appear on
  page two, or a weaker page of ours ranks instead of the right one, the fix
  is often a better title, a section, or internal links to the right page.
- Competitors that outrank us (kbeautyarabia.com and others found in
  results): the concern, ingredient and routine pages they have that we do
  not. Topics, never their text.
- **Low competition** = page one is forums, thin listicles, outdated posts or
  non-UAE stores, and nobody answers the question fully. Say in `why` what you
  saw on page one and why we can beat it.
- Never claim a position, click or impression number you did not see. Write
  "page 2 for …" from a search you ran, not an invented "position 14".

### Rank fast: the order of work (the owner: "the main goal is to get ranking asap in google, and ahead of the competitors")

Spend each round where a week's work moves furthest, in this order:

1. **Almost there (positions 8–20).** A page of ours on page two or the bottom
   of page one. A sharper title and description (meta), one missing section,
   and 2–3 internal links into it from strong pages usually beat a new
   article. These go first, every round.
2. **The wrong page ranks.** A weak page of ours outranks the right one: link
   the weak one to the right one with the search as the anchor, and fix titles
   so the two do not compete.
3. **Gaps the leaders left.** Questions on page one answered only by forums,
   thin lists, outdated posts or non-UAE shops. One complete, UAE-specific
   article with our in-stock products beats them.
4. **New ground** only after 1–3: broader topics, new routines.

Never chase a search where page one is all big brands' own sites or
government/medical bodies; say so in the report and move on.

### The race board (`rankings` in the report)

Track 10–20 searches that matter most for sales (concern + product type +
UAE/Dubai), the same ones each week so the owner sees movement. For each, run
the search and record what you saw: our position (1–100, or null when we are
not in the first results), our page, and up to five competitor domains above
us. Positions are what YOUR search showed that day; never estimate or invent
one, and keep the list stable week to week.

---

## 4. The file

```json
{
  "round": "2026-W51",
  "proposals": [ { ... }, { ... } ]
}
```

At most 30 ideas. Every idea has `type`, `title` (what the owner reads on the
card), `keyword` and `why`: the evidence (what page one looks like, the
competitor gap, the weak title) and the expected result, in plain English
(20 characters at least; reports may leave it empty). Addresses can be full
(`https://kbeautybliss.com/product/x/`) or paths (`/product/x/`).

**article**: a new article, or a routine guide (`"kind": "routine"` with
`"concern"` one of: hydration, dark-spots, acne, ageing, sensitivity, pores,
dullness, sun).
`slug`, `excerpt`, `meta_title` (≤ 60 characters), `meta_description`
(≤ 155), `tag`, `body_html` (h2/h3/p/ul/ol/table/strong/em/a only; no h1, no
images; 600+ characters of text), `products` (3–8 product page addresses),
`faq` ([{q, a}], 3–6 real questions from People also ask), `links_in`
([{from_url, anchor}], existing pages that should link to it; they become
separate link ideas once it is published), `sources` (https addresses you
relied on). The shop adds the product cards and FAQ under the article itself.

A routine guide: AM and PM steps in order (cleanse, tone, treat, moisturise,
sunscreen in the morning), one product per step with why it suits that
concern, how long before results, what not to combine, and a simpler 3-step
version for beginners.

**link**: an internal link inside an existing article. `source_url` (the
article's address), `sentence` (copied exactly from the article, 20+
characters, the anchor inside it once), `anchor` (the words that become the
link), `url` (the page it goes to: a product, collection, brand or article),
`position` (in words: "Section 'How to layer', second paragraph"). Links go
from strong pages to the page you want to rank, with descriptive anchors
(never "click here").

**meta**: a better Google title and description. `url` (the page),
`meta_title`, `meta_description`. Write for the click: the benefit, the
product type, a reason to choose us (authentic, UAE delivery) without claims
we cannot back. The owner can edit both on the card before approving.

**report**: one per round. `title` "Where we stand, week N", `html` with what
you looked at, what you found, what you proposed and why, and anything you
need from the owner. Short and plain.

The report also carries the race board:

```json
"rankings": [
  {"keyword": "korean sunscreen uae", "url": "/collections/sunscreen/", "position": 14,
   "leaders": ["kbeautyarabia.com", "noon.com", "amazon.ae"], "checked": "2026-12-21"},
  {"keyword": "pdrn serum dubai", "url": "", "position": null,
   "leaders": ["stylevana.com", "yesstyle.com"], "checked": "2026-12-21"}
]
```

At most 30 rows. `url` is OUR page (or empty when we have none), `leaders` are
bare domains of the shops above us. The desk shows the movement since last
week's report by itself.

---

## 5. The round, step by step

1. Read this file, `desk.sh notes`, and the sitemap.
2. Research (§3). Choose **3 articles** at most, **up to 10 links**, **up to
   10 title fixes**. Fewer, better.
3. Write. Read every article back as the shopper. Cut filler. Check every
   product address is in the sitemap and in stock, every sentence for a link
   is copied exactly, every source opens.
4. Validate the JSON (`python3 -m json.tool file.json`).
5. Send it with `desk.sh send` (§0). Finish with a three-line summary in the
   session. Change nothing in the repository: no commits, no pushes, no PRs.

The desk refuses anything the owner already rejected, so do not re-propose
the same article, link or title; find a different angle.

---

## 6. Voice

Warm, expert, plain. British/UAE English spelling. Second person. Short
paragraphs, real headings, a quick answer near the top. No hype words
("holy grail", "miracle"), no emojis.

---

## 7. Arabic

Not yet. When the owner asks, Arabic versions go through the shop's
translation console, never as separate thin pages.
