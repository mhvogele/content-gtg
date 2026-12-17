import base64, json, re, sys
import os
HERE = os.path.dirname(os.path.abspath(__file__))
src = os.path.join(HERE, '..', '..', 'editor') + '/'
OUT = os.path.join(HERE, 'out'); os.makedirs(OUT, exist_ok=True)
h = open(src+'index.html').read()
raw = open(src+'data/base.php').read(); base = raw[raw.index('\n')+1:]
json.loads(base)
b64 = lambda p, mt: f'data:{mt};base64,' + base64.b64encode(open(src+p,'rb').read()).decode()
font = b64('commissioner-latin.woff2','font/woff2'); vw = b64('vogele-v.svg','image/svg+xml'); vb = b64('vogele-v-schwarz.svg','image/svg+xml')
def rep(a, b, n=1):
    global h
    assert h.count(a) == n, (a, h.count(a)); h = h.replace(a, b)
rep('<link rel="icon" href="vogele-v-schwarz.svg" type="image/svg+xml">\n<link rel="stylesheet" href="sitemap.css">',
    '<meta name="claude:search" content="Browser-Vorschau eines Content-Editors mit Sitemap-Ansicht: Seiten als Baum mit farbigen Blöcken, per Drag &amp; Drop umordnen, zwischen Texten und Sitemap umschalten, Hintergrund wählen. Dunkle Oberfläche im VOGELE-Look. Daten bleiben nur im eigenen Browser.">\n<style>'+open(src+'sitemap.css').read()+'</style>')
rep('<title>Website-Texte GTG · VOGELE</title>', '<title>Website-Texte GTG · VOGELE – Sitemap-Vorschau</title>')
rep('url(commissioner-latin.woff2)', 'url('+font+')')
rep('<img src="vogele-v.svg" alt="">', '<img src="'+vw+'" alt="">')
rep('url(${base}commissioner-latin.woff2)', 'url('+font+')')
rep('<img src="${base}vogele-v-schwarz.svg" alt="">', '<img src="'+vb+'" alt="">')
rep("const fileUrl = (f, dl) => 'api.php?action=file&id='+encodeURIComponent(f.id)+(dl?'&download=1':'');", "const fileUrl = (f, dl) => window.__mockFile(f.id);")
rep('bitte mit Benutzername und Passwort anmelden.</p>', 'bitte mit Benutzername und Passwort anmelden.</p><p><b>Vorschau:</b> Benutzer <b>vogele</b> (Admin, darf die Sitemap ändern) oder <b>gtg</b> (nur Texte), Passwort beliebig. Alles bleibt in diesem Browser. Für gemeinsames Arbeiten einen zweiten Tab öffnen und mit dem anderen Benutzer anmelden.</p>')
rep('<script src="sitemap.js"></script>', '<script>window.__BASE__='+base.replace('</','<\\/')+';window.confirm=()=>true;window.prompt=()=>null;</script>\n<script>'+open(os.path.join(HERE, 'mock.js')).read()+'</script>\n<script>'+open(src+'sitemap.js').read()+'</script>')
open(os.path.join(OUT, 'vorschau.html'),'w').write(h)
print(len(h))
