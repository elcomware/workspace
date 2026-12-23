#!/usr/bin/env python3
"""Deterministically inventory the approved interim marketing source for full-site review.

This is a read-only review builder. It neither imports, publishes, nor contacts any provider.
"""
from pathlib import Path
import argparse
import ast
import hashlib
import json

ROOT = Path(__file__).resolve().parents[3]
SOURCE = ROOT / 'deploy/coming-soon/build.py'
ART = ROOT / 'deploy/coming-soon/art'
PROTOTYPE = ROOT / 'docs/prototype-v11/prototype/public'

def digest(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()

def literal_constants(path: Path) -> dict:
    constants = {}
    for node in ast.parse(path.read_text(encoding='utf-8')).body:
        if isinstance(node, ast.Assign) and len(node.targets) == 1 and isinstance(node.targets[0], ast.Name) and node.targets[0].id in {'COPY','EMAIL','LINKEDIN'}:
            constants[node.targets[0].id] = ast.literal_eval(node.value)
    return constants

def manifest() -> dict:
    c = literal_constants(SOURCE)
    fields = ('title','description','tagline','kicker','serviceHeading','serviceIntro','cards','approachHeading','approachIntro','steps','contactHeading','contactBody','location')
    source_copy = {lang: {field: c['COPY'][lang][field] for field in fields} for lang in ('en','fr')}
    for lang in ('en','fr'):
        # Do not carry over temporary-site notices or its no-accounts/no-forms privacy wording.
        source_copy[lang]['cards'] = [
            {'title': title, 'text': text, 'bullets': bullets, 'alt': alt}
            for title,text,bullets,alt in source_copy[lang]['cards']
        ]
        source_copy[lang]['steps'] = [{'title': title,'text': text} for title,text in source_copy[lang]['steps']]
    media = []
    def add(path, role, alt=None):
        media.append({'source': path.relative_to(ROOT).as_posix(), 'sha256': digest(path), 'bytes': path.stat().st_size,
                      'role': role, 'review': 'rights-and-placement-review-required',
                      **({'alt':alt} if alt else {})})
    for i,key in enumerate(('identity','digital','spaces')):
        add(ART / (key+'.webp'), 'service-concept-'+key, {lang: source_copy[lang]['cards'][i]['alt'] for lang in ('en','fr')})
    for lang in ('en','fr'):
        add(ART / ('share-'+lang+'.jpg'), 'social-card-'+lang)
    add(PROTOTYPE / 'brand/elcomware-dark.svg','brand-logo')
    add(PROTOTYPE / 'brand/favicon.svg','favicon')
    add(PROTOTYPE / 'images/elcomware-film.webp','hero-poster')
    paths=['','about','services','services/identity','services/technology','services/environment','contact','privacy',
           'work','work/school','work/library','work/ngo','work/reception','insights','insights/brand-guide','insights/handoffs','insights/shared-desk',
           'products','sectors','concepts','concepts/studio','concepts/work','concepts/institution','pricing','resources','discover','develop','deploy','letterhead','careers']
    assert len(paths)==len(set(paths))==30
    review=[]
    for path in paths:
        if not path: basis='interim-copy-candidate'
        elif path.startswith('services'): basis='interim-service-summary-candidate; full detail pending'
        elif path=='contact': basis='interim-contact-details-candidate; full form and privacy pending'
        elif path=='privacy': basis='full application privacy wording required'
        elif path=='pricing': basis='rates and offers require explicit owner approval'
        elif path.startswith('work'): basis='project evidence and image rights required; no fictional claims'
        else: basis='full-site editorial/tool review required'
        review.append({'family': path or 'home', 'en': '/en/'+path+'/' if path else '/en/', 'fr': '/fr/'+path+'/' if path else '/fr/',
                       'review': 'pending-full-site-approval','basis': basis})
    return {
        'schema': 1,
        'status':'review-only; no production import or publish approval',
        'target': {'organization':'elcomware-studio','site':'elcomware.com','home':'/en/','languages':['en','fr']},
        'source': {'path':SOURCE.relative_to(ROOT).as_posix(),'sha256':digest(SOURCE),'provenance':'Owner-approved temporary one-page release (PR 308); full Laravel use and placements need review'},
        'home':source_copy, 'public_contacts':{'email':c['EMAIL'],'linkedin':c['LINKEDIN'],'location':'Lomé, Togo'},
        'media':media,'route_review':review,
        'dynamic_review':['Every published offer and exact rate or quote-only label','Every new authored page and exact canonical slug','Public careers vacancies and contact/careers form behavior','Resource downloads and rights'],
        'excluded':['Temporary coming-soon notice','Interim static privacy statement','Fictional client projects, employee names, financial figures, unapproved offers or prices','Demo seeders and private application data'],
    }

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path, help='new local output JSON path (not a database)')
    parser.add_argument('--check', action='store_true', help='compare the supplied JSON with the source inventory without changing it')
    args=parser.parse_args()
    data=manifest()
    fingerprint=hashlib.sha256(json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
    if args.check:
        if json.loads(args.output.read_text(encoding='utf-8')) != data:
            raise SystemExit('Review inventory changed; regenerate and review the new fingerprint.')
        print('Review inventory matches; canonical SHA256:', fingerprint)
    else:
        with args.output.open('x', encoding='utf-8') as output:
            output.write(json.dumps(data,ensure_ascii=False,indent=4)+'\n')
        print('Review inventory generated; canonical SHA256:', fingerprint)

if __name__=='__main__':
    main()
