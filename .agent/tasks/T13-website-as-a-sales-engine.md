# T13 · The public website as a marketing and sales engine

> Status: **brief**. The goals, rules and page plan below are agreed. The numbered build steps are
> written when this task is next in line (after the sidebar regroup T12, which moves the website
> under Marketing). Do not start it before then.

**Goal.** The public site is not a brochure. It must show the work, **and** turn visitors into
enquiries, enquiries into qualified opportunities, and opportunities into signed work. Every page
has one job and one main call to action. The CMS (Publishing) becomes a real marketing tool: pages,
offers, case studies, landing pages, lead capture and results, all measured back to revenue.

## What exists today (read before planning)

- Public pages in `resources/js/pages/site/` (home, story, three service pages, eight offer pages,
  four case studies under "work", three articles, pricing, discover/brief, contact, careers,
  resources/downloads, concepts), content in `resources/js/pages/site/content/entries.json` and
  the CMS, English and French (`/en/…`, `/fr/…`).
- Enquiries already flow to Sales: `POST /site/{organization}/enquiries` (Modules/Sales,
  `PublicEnquiryController`), converted to accounts and opportunities in the pipeline.
- Campaigns exist in Modules/Marketing. Offers and prices in Modules/Catalogue. Media slots for site
  images in the media library (`resources/js/lib/media-slots.ts`).

## The funnel the site must serve

```
Visit (search, social, campaign, referral)
  → understands the offer in 5 seconds (clear promise, who it is for, proof)
  → engages (case study, pricing, a guide download, the brief tool)
  → enquires (short form, booking a call, WhatsApp, the project brief)
  → qualified in Sales (source and campaign attached automatically)
  → proposal → signed → project in Delivery → revenue in Finance
```

Each step is measured, and the Marketing workspace shows the whole chain per campaign and per page:
visits → enquiries → qualified → proposals → won → revenue (through contracts; Marketing never
imports Sales or Finance).

## Page plan: the job of each page

| Page                                              | Its one job                                         | Main call to action                                  | Must contain                                                                                                                                                                                                 |
| ------------------------------------------------- | --------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Home                                              | Say what we do, for whom, and why us, in one screen | "Start a project" (brief) + secondary "See our work" | Promise in one line, the three service areas as cards, proof strip (client logos, a key result, a short quote, only real ones), featured case study, offers teaser, process in 4 steps, final call to action |
| Service pages (identity, technology, environment) | Make a buyer in that area confident                 | "Talk to us about <service>"                         | The problem we solve, outcomes, what is included, related offers with "from" prices, a relevant case study, FAQ, call to action                                                                              |
| Offer pages (8)                                   | Sell one packaged offer                             | "Request this offer" (pre-filled form)               | Who it is for, what you get (deliverables), timeline, price or "from" price from Catalogue, what we need from you, case study, FAQ, guarantee/terms in plain words                                           |
| Work / case studies                               | Prove results                                       | "Get a similar result"                               | Client, challenge, what we did, measurable results, images, quote from the client (only real, with permission), the offer used, call to action                                                               |
| Pricing                                           | Remove price uncertainty                            | "Get an exact quote"                                 | Offers with prices from Catalogue, what changes the price, payment terms, FAQ                                                                                                                                |
| Discover / brief                                  | Capture a qualified lead                            | Submit the brief                                     | Short steps, progress, save and continue, instant summary, "what happens next" with times                                                                                                                    |
| Contact                                           | Make contact effortless                             | Form, call, WhatsApp, visit                          | Short form (name, organisation, email/phone, need), response time promise, office address and map, languages                                                                                                 |
| Resources / downloads                             | Earn trust and contact details                      | Download (optional email for updates)                | Guides and templates, each linking to the related offer                                                                                                                                                      |
| Articles                                          | Bring search and social traffic                     | Related offer or newsletter                          | Useful content, author, date, related case study and offer                                                                                                                                                   |
| Story / about                                     | Make people trust the team                          | "Meet us" / "Start a project"                        | Team with real photos, values, how we work, locations                                                                                                                                                        |
| Careers                                           | Hire                                                | Apply                                                | Open roles from People module                                                                                                                                                                                |
| Landing pages (new)                               | Serve one campaign                                  | One action only                                      | Built in the page builder from blocks; no main menu distractions; tied to a campaign                                                                                                                         |

## Marketing tools to add in the CMS and Marketing workspace

- **Conversion blocks** for the page builder: hero with call to action, proof strip (logos),
  testimonial, case-study card, offer card with price, pricing table, FAQ, process steps, lead form,
  booking link, WhatsApp button, newsletter signup, final call-to-action band.
- **Lead capture everywhere** goes to the same Sales enquiry endpoint with: page, offer, campaign,
  UTM source/medium/campaign, referrer, language. No form writes to its own table.
- **Landing pages** per campaign, with their own URL and the campaign attached automatically.
- **Attribution and results** in Marketing: per page and per campaign, visits (privacy-respecting
  counting without third-party trackers by default), enquiries, conversion rate, qualified
  opportunities, won value. Only from real data.
- **SEO**: title, description, social image (media slot), canonical URL, structured data
  (Organisation, Service, Offer, Article), sitemap, hreflang for English/French, fast pages (image
  sizes from the media library, no layout shift).
- **Social proof library**: testimonials, client logos and results stored once (with the client's
  permission recorded) and reused in blocks.
- **Calls to action that follow up**: every enquiry gets an instant confirmation email in the
  visitor's language and appears in Sales within seconds, assigned by rule.
- Later: A/B tests of hero and call-to-action text, exit-intent offers (only after the basics work).

## Rules for this task (in addition to the whole guide)

- **Never invent** testimonials, client names, logos, quotes, results, ratings or numbers. Use only
  content that exists in the CMS or that the owner supplies. Where proof is missing, the page shows
  the section in the editor as "Needs real content" and hides it on the public site.
- Prices come only from Catalogue; no hard-coded prices.
- Every page works in English and French; no text hard-coded in components (CMS or translation files).
- The public site uses the brand look (`resources/css/v11/site/…`), lively and image-rich, with real
  photos from the media library; mobile first (most visitors are on phones).
- Accessibility: proper headings, alt text from the media library, contrast, keyboard use, forms with
  clear errors.
- Performance budget: largest content visible in under 2.5 s on a mid-range phone; no blocking
  third-party scripts.
