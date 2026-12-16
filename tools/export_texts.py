#!/usr/bin/env python3
"""Export the GTG website texts from the editor data into texts/.

Reads editor/data/base.php (start texts) and, if given, an edits.php from the
hosted editor, merges them the same way the editor does, and writes:

  texts/content.json      merged pages and blocks (HTML per block)
  texts/pages/*.html      one HTML file per page (same HTML as the editor), for reading and diffs

Usage:
  python3 tools/export_texts.py                     # base texts only
  python3 tools/export_texts.py path/to/edits.php   # base + GTG's edits
"""
import html
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BASE = ROOT / "editor" / "data" / "base.php"
OUT = ROOT / "texts"


def read_guarded(path):
    raw = Path(path).read_text(encoding="utf-8")
    return json.loads(raw.split("\n", 1)[1]) if "\n" in raw else None


def page_html(p, titles):
    e = html.escape
    out = [f"<h1>{e(p['title'])}</h1>"]
    if p["parent"]:
        out.append(f'<p class="meta">Parent: {e(titles.get(p["parent"], p["parent"]))}</p>')
    if p["note"]:
        out.append(f'<p class="note">{e(p["note"])}</p>')
    for b in p["blocks"]:
        out.append(f'<section id="{e(b["id"])}"><p class="lab">{e(b["label"])}</p>\n{b["text"]}')
        if b["files"]:
            out.append(f'<p class="meta">Attachments: {e(", ".join(b["files"]))}</p>')
        out.append("</section>")
    body = "\n".join(out)
    return (f'<!DOCTYPE html>\n<html lang="en"><head><meta charset="utf-8"><title>{e(p["title"])} – GTG Website-Texte</title>\n'
            '<style>body{font-family:Figtree,Arial,sans-serif;max-width:820px;margin:2em auto;padding:0 1em;line-height:1.5}'
            '.lab,.meta{color:#888;font-size:.85em;margin:2em 0 .3em}.note{background:#fff6b8;padding:.5em .8em}'
            'h6{color:#888;font-size:.8em;margin:1em 0 0}section{border-top:1px solid #ddd}</style></head>\n'
            f"<body>\n{body}\n</body></html>\n")


def merge(pages, edits):
    blocks = (edits or {}).get("blocks", {}) or {}
    added = (edits or {}).get("added", {}) or {}
    files = (edits or {}).get("files", {}) or {}
    result = []
    for p in pages:
        bl = []
        for b in p["blocks"]:
            e = blocks.get(b["id"])
            text = e["text"] if e else b["text"]
            if text == "":
                continue  # removed in the editor
            bl.append({"id": b["id"], "label": b["label"], "text": text,
                       "files": [f.get("name") for f in files.get(b["id"], [])]})
        new = sorted((a for a in added.items() if a[1].get("page") == p["id"]),
                     key=lambda a: a[1].get("created", 0))
        for bid, a in new:
            bl.append({"id": bid, "label": a.get("label", bid), "text": a["text"],
                       "files": [f.get("name") for f in files.get(bid, [])]})
        result.append({k: p[k] for k in ("id", "title", "parent", "note")} | {"blocks": bl})
    return result


def main():
    pages = read_guarded(BASE)
    edits = read_guarded(sys.argv[1]) if len(sys.argv) > 1 else None
    merged = merge(pages, edits)
    OUT.mkdir(exist_ok=True)
    (OUT / "content.json").write_text(
        json.dumps(merged, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    pdir = OUT / "pages"
    pdir.mkdir(exist_ok=True)
    for old in [*pdir.glob("*.md"), *pdir.glob("*.html")]:
        old.unlink()
    titles = {p["id"]: p["title"] for p in merged}
    for i, p in enumerate(merged, 1):
        (pdir / f"{i:02d}-{p['id']}.html").write_text(page_html(p, titles), encoding="utf-8")
    print(f"{len(merged)} pages, {sum(len(p['blocks']) for p in merged)} blocks -> {OUT}")


if __name__ == "__main__":
    main()
