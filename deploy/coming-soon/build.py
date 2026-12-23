#!/usr/bin/env python3
"""Build the bilingual, single-page Elcomware interim marketing site."""
from pathlib import Path
import argparse
import base64
import hashlib
from html import escape
import json
import shutil

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[1]
ASSETS = REPO / "docs/prototype-v11/prototype/public"
ORIGIN = "https://elcomware.com"
LINKEDIN = "https://www.linkedin.com/company/elcomware/"
EMAIL = "contact@elcomware.com"

COPY = {
    "en": {
        "title": "Work should fit people.",
        "headline": "Work should fit <em>people.</em>",
        "description": "Building customised solutions that help people work better. Brand identity, custom software and digital workflows, ergonomic hardware and spaces.",
        "tagline": "Building customised solutions that help people work better.",
        "skip": "Skip to content", "services": "Services", "method": "Our approach", "contact": "Contact", "emailLabel": "Email",
        "other": "FR", "otherLabel": "Français", "kicker": "Design and engineering studio · Lomé, Togo",
        "notice": "Our full website is coming soon. We’re open for project enquiries.",
        "cta": "Start a conversation", "explore": "Explore our services",
        "serviceHeading": "Solutions built around your people.",
        "serviceIntro": "From your organisation’s first impression to the tools and spaces that support daily work, we make design practical, coherent and easier to use.",
        "cards": [
            ("Brand & identity systems", "Give your organisation a clear, consistent identity at every point of contact.", [
                "Brand strategy, naming and messaging", "Logos, visual identity and brand guidelines", "Stationery, presentations and digital brand assets",
            ], "Brand identity design concept"),
            ("Custom software & digital workflows", "Make information, tasks and decisions easier to manage with technology tailored to your operations.", [
                "Institutional websites and content management", "Custom web applications and business platforms", "Workflow automation, integrations and reporting",
            ], "Digital workspace interface concept"),
            ("Ergonomic hardware & spaces", "Create work environments that are comfortable, effective and suited to the people using them.", [
                "Workspace and workstation planning", "Hardware selection and equipment integration", "Installation, training and practical support",
            ], "Ergonomic workstation concept"),
        ],
        "approachHeading": "From listening to lasting use.",
        "approachIntro": "We start with your purpose, people and constraints, then carry the work through to practical use.",
        "steps": [("Discover", "Listen, clarify identity and understand how your team works."), ("Develop", "Design and engineer a solution fitted to your context."), ("Deploy", "Implement, test, train and support the handover.")],
        "contactHeading": "What would make work easier for your team?",
        "contactBody": "We collaborate with institutions and organisations in Togo and beyond. Tell us about your project; let’s find the right starting point.",
        "location": "Lomé, Togo", "linkedin": "Follow Elcomware on LinkedIn",
        "privacy": "This informational site has no account or enquiry form. For project enquiries, please email only the information required for your request.",
        "copyright": "All rights reserved.",
    },
    "fr": {
        "title": "Le travail à votre mesure.",
        "headline": "Le travail à <em>votre mesure.</em>",
        "description": "Des solutions sur mesure pour mieux travailler. Identité de marque, logiciels et processus numériques, équipements et espaces ergonomiques.",
        "tagline": "Des solutions sur mesure pour mieux travailler.",
        "skip": "Aller au contenu", "services": "Services", "method": "Notre méthode", "contact": "Contact", "emailLabel": "E-mail",
        "other": "EN", "otherLabel": "English", "kicker": "Studio de design et ingénierie · Lomé, Togo",
        "notice": "Notre site complet arrive bientôt. Parlons dès maintenant de votre projet.",
        "cta": "Parlons de votre projet", "explore": "Découvrir nos services",
        "serviceHeading": "Des solutions pensées pour vos équipes.",
        "serviceIntro": "De la première impression aux outils et espaces de travail, nous concevons des solutions pratiques, cohérentes et faciles à utiliser.",
        "cards": [
            ("Marque et identité", "Construisez une identité claire et cohérente à chaque point de contact.", [
                "Stratégie de marque, nom et messages", "Logos, identité visuelle et charte graphique", "Papeterie, présentations et supports numériques",
            ], "Concept d’identité visuelle"),
            ("Logiciels et processus numériques", "Simplifiez la gestion des informations, des tâches et des décisions grâce à des outils adaptés à votre activité.", [
                "Sites institutionnels et gestion de contenu", "Applications web et plateformes métier", "Automatisation, intégrations et rapports",
            ], "Concept d’interface de travail numérique"),
            ("Équipements et espaces ergonomiques", "Aménagez un environnement confortable et efficace, adapté à celles et ceux qui l’utilisent.", [
                "Conception des espaces et postes de travail", "Choix et intégration des équipements", "Installation, formation et accompagnement",
            ], "Concept de poste de travail ergonomique"),
        ],
        "approachHeading": "De l’écoute à l’usage.",
        "approachIntro": "Nous partons de votre mission, de vos équipes et de vos contraintes pour aboutir à une solution prête à l’usage.",
        "steps": [("Découvrir", "Écouter, clarifier l’identité et comprendre le travail quotidien."), ("Développer", "Concevoir une solution adaptée à votre contexte."), ("Déployer", "Mettre en œuvre, tester, former et accompagner.")],
        "contactHeading": "Comment faciliter le travail de votre équipe ?",
        "contactBody": "Nous collaborons avec les institutions et organisations au Togo et au-delà. Parlez-nous de votre projet ; définissons ensemble le bon point de départ.",
        "location": "Lomé, Togo", "linkedin": "Suivre Elcomware sur LinkedIn",
        "privacy": "Ce site d’information ne contient ni compte ni formulaire. Pour nous écrire, partagez uniquement les informations nécessaires à votre demande.",
        "copyright": "Tous droits réservés.",
    },
}

LINKEDIN_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect width="24" height="24" rx="3" fill="#0A66C2"/><path fill="#fff" d="M6 9h2.6v9H6zm1.3-4a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3m3.1 4H13v1.2c.4-.7 1.3-1.5 2.8-1.5 2.8 0 3.3 1.8 3.3 4.2V18h-2.6v-4.5c0-1.1 0-2.4-1.5-2.4s-1.8 1.2-1.8 2.3V18h-2.8z"/></svg>'
ARROW = '<svg class="arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 18 18 6M8 6h10v10"/></svg>'
DOWN = '<svg class="arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 5v14m-6-6 6 6 6-6"/></svg>'
PIN = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>'

def page(lang):
    x = COPY[lang]
    t = lambda key: escape(x[key], quote=True)
    href = "/" if lang == "en" else "/fr/"
    other = "/fr/" if lang == "en" else "/"
    cards = []
    for (title, detail, bullets, alt), image, key in zip(x["cards"], ("identity", "digital", "spaces"), ("identity", "digital", "spaces")):
        items = "".join(f"<li>{escape(v)}</li>" for v in bullets)
        cards.append(f'<article class="service" id="{key}"><figure><img src="/images/{image}.webp" alt="{escape(alt)}" loading="lazy" width="1024" height="760"></figure><h3>{escape(title)}</h3><p>{escape(detail)}</p><ul>{items}</ul></article>')
    steps = "".join(f'<article class="step"><span class="number">0{i + 1}</span><h3>{escape(title)}</h3><p>{escape(desc)}</p></article>' for i, (title, desc) in enumerate(x["steps"]))
    return f"""<!doctype html>
<html lang="{lang}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Elcomware · {t('title')}</title>
<meta name="description" content="{t('description')}"><meta name="robots" content="index,follow">
<link rel="canonical" href="{ORIGIN}{href}"><link rel="alternate" hreflang="en" href="{ORIGIN}/"><link rel="alternate" hreflang="fr" href="{ORIGIN}/fr/"><link rel="alternate" hreflang="x-default" href="{ORIGIN}/">
<meta property="og:type" content="website"><meta property="og:site_name" content="Elcomware"><meta property="og:title" content="Elcomware · {t('title')}"><meta property="og:description" content="{t('description')}"><meta property="og:url" content="{ORIGIN}{href}"><meta property="og:image" content="{ORIGIN}/brand/share-{lang}.jpg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="627"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="{ORIGIN}/brand/share-{lang}.jpg">
<link rel="icon" href="/brand/favicon.svg" type="image/svg+xml"><link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/images/hero.webp" as="image"><link rel="stylesheet" href="/site.css">
</head><body>
<a class="skip" href="#main">{t('skip')}</a>
<header class="mast"><div class="wrap mast-row">
<a class="brand" href="{href}" aria-label="Elcomware"><img src="/brand/elcomware-dark.svg" width="180" height="47" alt="Elcomware"></a>
<nav aria-label="{t('services')}"><a href="#services">{t('services')}</a><a href="#approach">{t('method')}</a><a href="#contact">{t('contact')}</a></nav>
<div class="mast-actions"><a class="lang" href="{other}" hreflang="{'fr' if lang == 'en' else 'en'}" lang="{'fr' if lang == 'en' else 'en'}" aria-label="{t('otherLabel')}">{t('other')}</a><a class="lang nav-contact" href="mailto:{EMAIL}">{t('emailLabel')} {ARROW}</a></div>
</div></header>
<main id="main">
<section class="hero"><div class="wrap hero-inner"><div class="hero-copy"><p class="eyebrow">{t('kicker')}</p><h1>{x['headline']}</h1><p class="tagline">{t('tagline')}</p><div class="actions"><a class="btn" href="mailto:{EMAIL}">{t('cta')}{ARROW}</a><a class="text-link" href="#services">{t('explore')} {DOWN}</a></div><p class="notice">{t('notice')}</p></div></div></section>
<section class="services wrap" id="services"><div class="section-head"><div><p class="eyebrow">{t('services')}</p><h2>{t('serviceHeading')}</h2></div><p>{t('serviceIntro')}</p></div><div class="service-grid">{''.join(cards)}</div></section>
<section class="approach" id="approach"><div class="wrap approach-grid"><div class="intro"><p class="eyebrow">{t('method')}</p><h2>{t('approachHeading')}</h2><p>{t('approachIntro')}</p></div><div class="steps">{steps}</div></div></section>
<section class="contact" id="contact"><div class="wrap contact-layout"><div><p class="eyebrow">{t('contact')}</p><h2>{t('contactHeading')}</h2><p>{t('contactBody')}</p></div><div class="contact-details"><a class="email" href="mailto:{EMAIL}">{EMAIL}</a><div class="location">{PIN}<span>{t('location')}</span></div><a class="linkedin" href="{LINKEDIN}">{LINKEDIN_ICON}<span>{t('linkedin')}</span>{ARROW}</a></div></div></section>
</main><footer class="foot" id="privacy"><div class="wrap"><p>© 2026 Elcomware. {t('copyright')}</p><p>{t('privacy')}</p></div></footer>
</body></html>"""

def build(out):
    if out.exists():
        raise SystemExit("Choose a new destination; existing builds are not overwritten.")
    out.mkdir(parents=True)
    (out / "dist").mkdir()
    public = out / "dist"
    for path in ("brand", "fonts", "images", "fr"):
        (public / path).mkdir()
    for name in ("elcomware-dark.svg", "favicon.svg"):
        shutil.copyfile(ASSETS / "brand" / name, public / "brand" / name)
    for name in ("manrope.woff2", "newsreader.woff2", "manrope-variable-OFL.txt", "newsreader-OFL.txt"):
        shutil.copyfile(ASSETS / "fonts" / name, public / "fonts" / name)
    shutil.copyfile(ASSETS / "images/elcomware-film.webp", public / "images/hero.webp")
    for name in ("identity.webp", "digital.webp", "spaces.webp"):
        shutil.copyfile(HERE / "art" / name, public / "images" / name)
    for lang in ("en", "fr"):
        shutil.copyfile(HERE / "art" / f"share-{lang}.jpg", public / "brand" / f"share-{lang}.jpg")
    shutil.copyfile(HERE / "site.css", public / "site.css")
    (public / "index.html").write_text(page("en"), encoding="utf-8")
    (public / "fr/index.html").write_text(page("fr"), encoding="utf-8")
    (public / "404.html").write_text('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Page not found · Elcomware</title><link rel="stylesheet" href="/site.css"><main class="wrap" style="padding-block:3rem"><h1>Page not found · Page introuvable</h1><p><a href="/">English homepage</a> · <a href="/fr/">Accueil français</a></p></main></html>', encoding="utf-8")
    (public / "robots.txt").write_text(f"User-agent: *\nAllow: /\nSitemap: {ORIGIN}/sitemap.xml\n")
    (public / "sitemap.xml").write_text(f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>{ORIGIN}/</loc></url><url><loc>{ORIGIN}/fr/</loc></url></urlset>\n')
    manifest = {}
    for file in sorted(public.rglob("*")):
        if file.is_file():
            raw = file.read_bytes()
            digest = hashlib.sha256(base64.b64encode(raw) + file.suffix.lstrip(".").encode()).hexdigest()[:32]
            manifest["/" + file.relative_to(public).as_posix()] = {"hash": digest, "size": len(raw)}
    (out / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")
    print(f"Two canonical pages; {len(manifest)} static assets, {sum(a['size'] for a in manifest.values())} bytes")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    build(parser.parse_args().output.resolve())
