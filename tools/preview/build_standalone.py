import os
__file__ = os.path.abspath(__file__)
exec(open(os.path.join(os.path.dirname(__file__), 'build.py')).read().replace("open(os.path.join(OUT, 'vorschau.html'),'w').write(h)\nprint(len(h))", ""))
# Eigenständiger Sitemap-Builder zum Testen: ohne Anmeldung, ohne Texteditor
rep('<title>Website-Texte GTG · VOGELE – Sitemap-Vorschau</title>', '<title>Sitemap-Builder · VOGELE – Testversion</title>')
rep('content="Browser-Vorschau eines Content-Editors mit Sitemap-Ansicht:', 'content="Sitemap-Builder zum Testen ohne Anmeldung:')
rep("const me = () => sessionStorage.getItem(K+'user') || '';", "const me = () => sessionStorage.getItem(K+'user') || 'vogele';")
css = """<style>
#segT,#chgBtn,#exp,#out,#helpBtn,#undoBtn,.smside a.btn[href]:not([href^="#sitemap"]),.smside .smblk .att{display:none!important}
.role{display:inline-flex;border:1px solid #ffffff2e}.role button{background:transparent;border:0;color:#9b9c9b;padding:9px 14px;min-height:42px;font:inherit;font-weight:600;cursor:pointer}.role button.on{background:#fff;color:#000}
#resetDemo{white-space:nowrap}
</style>"""
h = h.replace('</style></head>', '</style>' + css + '</head>', 1)
rep('<button class="btn" id="out" title="Abmelden">Abmelden</button>',
    '<button class="btn" id="out" title="Abmelden">Abmelden</button><span class="role" role="group" aria-label="Ansicht testen als"><button data-role="vogele" title="Darf Struktur, Farben und Hintergrund ändern">Admin</button><button data-role="gtg" title="Sieht alles, kann nur Texte zu Blöcken hinterlegen">Kunde</button></span><button class="btn" id="resetDemo" title="Alle Änderungen dieser Testversion verwerfen">Zurücksetzen</button>')
boot = """<script>
{
  const K = 'gtg-smb-';
  // Jede nicht-Sitemap-Adresse führt zurück in die Sitemap
  const fix = () => { const r = decodeURIComponent(location.hash.slice(1)).split('/'); if(r[0] !== 'sitemap') history.replaceState(null, '', '#sitemap' + (r[0] && r[0] !== 'changes' ? '/' + r[0] + (r[1] ? '/' + r[1] : '') : '')) };
  fix(); window.addEventListener('hashchange', fix, true);
  try{ localStorage.setItem('gtg-help-vogele', '1'); localStorage.setItem('gtg-help-gtg', '1') }catch(e){}
  const mark = () => { const u = sessionStorage.getItem(K+'user') || 'vogele'; document.querySelectorAll('.role button').forEach(b => b.classList.toggle('on', b.dataset.role === u)) };
  document.addEventListener('click', e => {
    const b = e.target.closest('.role button');
    if(b){ sessionStorage.setItem(K+'user', b.dataset.role); location.reload() }
    if(e.target.closest('#resetDemo')){ for(const k of Object.keys(localStorage)) if(k.startsWith(K) || k.startsWith('gtg-sm-')) localStorage.removeItem(k); sessionStorage.removeItem('gtg-sm-view'); location.reload() }
  });
  addEventListener('DOMContentLoaded', mark); mark();
}
</script>"""
rep('<script src="sitemap.js">', '<script src="sitemap.js">') if False else None
# Leerer Start: keine vorgebauten Seiten, nur „Startseite“; eigener Speicher, getrennt von der Vorschau
import re
h, n = re.subn(r'<script>window\.__BASE__=.*?</script>', lambda m: '<script>window.__BASE__=[];window.__MOCK_PREFIX__="gtg-smb-";window.confirm=()=>true;window.prompt=()=>null;</script>', h, count=1, flags=re.S)
assert n == 1
h = h.replace('<script>window.__BASE__=', boot + '\n<script>window.__BASE__=', 1)
open(os.path.join(OUT, 'sitemap-builder.html'),'w').write(h)
print(len(h))
