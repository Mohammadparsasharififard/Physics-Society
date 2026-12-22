"""Build the four account-independent documents served verbatim by the front controller.

Repo layout: run from the repository root (where router.php lives).
    python3 staging/build-public.py
"""
import json
from html import escape
from pathlib import Path

QCAT = Path(__file__).resolve().parents[1] / 'qcat'
PUBLIC = {
    'home': ('/', 'خانه'),
    'events': ('/events', 'رویدادها'),
    'paradox': ('/events', 'مسابقه بزرگ فیزیک پارادوکس'),
    'about': ('/about', 'معرفی انجمن'),
}


def read(path):
    return (QCAT / path).read_text(encoding='utf-8')


def build():
    layout = read('layout.html')
    nav = json.loads(read('navigation.json'))
    destination = QCAT / 'public-pages'
    destination.mkdir(exist_ok=True)
    for name, (active, title) in PUBLIC.items():
        links = []
        for href, label in nav.items():
            current = ' aria-current="page"' if href == active else ''
            links.append(f'<a href="{escape(href)}"{current}>{escape(label)}</a>')
        content = read(f'views/{name}.html').replace('{{facts}}', read('views/facts.html'))
        assets = ''
        if name == 'home':
            content = content.replace('{{art}}', read('art/hero.html'))
            assets = '<link rel="stylesheet" href="/qcat/art/art.css"><script defer src="/qcat/art/motion.js"></script>'
        document = layout.replace('{{title}}', escape(title)).replace('{{assets}}', assets)
        document = document.replace('{{navigation}}', ''.join(links)).replace('{{content}}', content)
        if '{{' in document or '<?' in document:
            raise ValueError(f'Unresolved template in {name}')
        (destination / f'{name}.html').write_text(document, encoding='utf-8', newline='\n')
        print(f'built public-pages/{name}.html')


if __name__ == '__main__':
    build()
