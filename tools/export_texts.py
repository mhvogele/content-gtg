#!/usr/bin/env python3
"""Export the GTG website texts from the editor data into texts/.

Reads editor/data/base.php (start texts) and, if given, an edits.php from the
hosted editor, merges them the same way the editor does, and writes:

  texts/content.json      merged pages and blocks (HTML per block)
  texts/pages/*.md        one Markdown file per page, for reading and diffs

Usage:
  python3 tools/export_texts.py                     # base texts only
  python3 tools/export_texts.py path/to/edits.php   # base + GTG's edits
"""
import html
import json
import re
import sys
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BASE = ROOT / "editor" / "data" / "base.php"
OUT = ROOT / "texts"


def read_guarded(path):
    raw = Path(path).read_text(encoding="utf-8")
    return json.loads(raw.split("\n", 1)[1]) if "\n" in raw else None


class ToMarkdown(HTMLParser):
    PREFIX = {"h2": "## ", "h3": "### ", "h6": "###### "}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.lines, self.cur, self.list_depth = [], "", 0

    def flush(self):
        if self.cur.strip():
            self.lines.append(self.cur.rstrip())
        self.cur = ""

    def handle_starttag(self, tag, attrs):
        if tag in ("p", "h2", "h3", "h6"):
            self.flush()
            self.cur = self.PREFIX.get(tag, "")
        elif tag == "li":
            self.flush()
            self.cur = "- "
        elif tag in ("ul", "ol"):
            self.flush()
        elif tag in ("strong", "b"):
            self.cur += "**"
        elif tag in ("em", "i"):
            self.cur += "*"
        elif tag == "u":
            self.cur += "<u>"
        elif tag == "br":
            self.cur += "  \n"

    def handle_endtag(self, tag):
        if tag in ("p", "h2", "h3", "h6", "li", "ul", "ol"):
            self.flush()
        elif tag in ("strong", "b"):
            self.cur += "**"
        elif tag in ("em", "i"):
            self.cur += "*"
        elif tag == "u":
            self.cur += "</u>"

    def handle_data(self, data):
        self.cur += re.sub(r"\s+", " ", data)


def to_md(text):
    if "<" not in text:  # plain/markdown text
        return text.strip()
    p = ToMarkdown()
    p.feed(text)
    p.flush()
    out = []
    for line in p.lines:
        if out and not (line.startswith("- ") and out[-1].startswith("- ")):
            out.append("")
        out.append(line)
    return "\n".join(out)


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
    for old in pdir.glob("*.md"):
        old.unlink()
    titles = {p["id"]: p["title"] for p in merged}
    for i, p in enumerate(merged, 1):
        md = [f"# {p['title']}", ""]
        if p["parent"]:
            md += [f"Parent: {titles.get(p['parent'], p['parent'])}", ""]
        if p["note"]:
            md += [f"> Note: {p['note']}", ""]
        for b in p["blocks"]:
            md += [f"<!-- block: {b['id']} -->", f"## [{b['label']}]", "", to_md(b["text"]), ""]
            if b["files"]:
                md += ["Attachments: " + ", ".join(b["files"]), ""]
        (pdir / f"{i:02d}-{p['id']}.md").write_text("\n".join(md).rstrip() + "\n", encoding="utf-8")
    print(f"{len(merged)} pages, {sum(len(p['blocks']) for p in merged)} blocks -> {OUT}")


if __name__ == "__main__":
    main()
