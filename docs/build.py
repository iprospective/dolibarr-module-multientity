#!/usr/bin/env python3
"""Render docs/*.md into docs/site/*.html (standard library only).

Supports the Markdown subset used by these documents: headings, paragraphs,
bullet and numbered lists, pipe tables, fenced code, inline code, bold, italic, links.
Usage: python3 docs/build.py
"""
import html
import pathlib
import re

DOCS = pathlib.Path(__file__).resolve().parent
SITE = DOCS / "site"
PAGES = {"specs.md": "index.html", "CDC.md": "cdc.html"}

CSS = """body{font:16px/1.55 system-ui,sans-serif;max-width:60rem;margin:2rem auto;padding:0 1rem;color:#1f2328}
h1,h2,h3{line-height:1.25}h2{border-bottom:1px solid #d0d7de;padding-bottom:.3rem;margin-top:2rem}
table{border-collapse:collapse;width:100%;margin:1rem 0;font-size:.95rem}
th,td{border:1px solid #d0d7de;padding:.4rem .6rem;text-align:left;vertical-align:top}th{background:#f6f8fa}
code{background:#f6f8fa;padding:.1rem .3rem;border-radius:4px;font-size:.9em}
pre{background:#f6f8fa;padding:1rem;overflow:auto}pre code{padding:0}
@media (prefers-color-scheme:dark){body{background:#0d1117;color:#e6edf3}th{background:#161b22}
code,pre{background:#161b22}th,td,h2{border-color:#30363d}a{color:#58a6ff}}"""


def inline(text):
    """Escape then apply inline markup; code spans are protected first."""
    parts = re.split(r"(`[^`]+`)", text)
    out = []
    for part in parts:
        if part.startswith("`") and part.endswith("`") and len(part) > 1:
            out.append("<code>" + html.escape(part[1:-1]) + "</code>")
            continue
        s = html.escape(part)
        s = re.sub(r"\[([^\]]+)\]\(([^)\s]+)\)", r'<a href="\2">\1</a>', s)
        s = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", s)
        s = re.sub(r"(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])", r"<em>\1</em>", s)
        out.append(s)
    return "".join(out)


def cells(row):
    return [c.strip() for c in row.strip().strip("|").split("|")]


def render(md):
    lines = md.split("\n")
    out, i, title = [], 0, ""
    while i < len(lines):
        line = lines[i]
        if line.startswith("```"):
            i += 1
            code = []
            while i < len(lines) and not lines[i].startswith("```"):
                code.append(lines[i])
                i += 1
            out.append("<pre><code>" + html.escape("\n".join(code)) + "</code></pre>")
            i += 1
            continue
        m = re.match(r"^(#{1,6})\s+(.*)$", line)
        if m:
            level = len(m.group(1))
            title = title or m.group(2)
            out.append(f"<h{level}>{inline(m.group(2))}</h{level}>")
            i += 1
            continue
        if line.startswith("|") and i + 1 < len(lines) and re.match(r"^\|[\s:|-]+\|$", lines[i + 1].strip()):
            head = "".join(f"<th>{inline(c)}</th>" for c in cells(line))
            i += 2
            body = []
            while i < len(lines) and lines[i].startswith("|"):
                body.append("<tr>" + "".join(f"<td>{inline(c)}</td>" for c in cells(lines[i])) + "</tr>")
                i += 1
            out.append(f"<table><thead><tr>{head}</tr></thead><tbody>{''.join(body)}</tbody></table>")
            continue
        m = re.match(r"^(\s*)([-*]|\d+\.)\s+(.*)$", line)
        if m:
            tag = "ol" if m.group(2)[0].isdigit() else "ul"
            items = []
            while i < len(lines):
                m = re.match(r"^\s*([-*]|\d+\.)\s+(.*)$", lines[i])
                if not m:
                    break
                items.append(f"<li>{inline(m.group(2))}</li>")
                i += 1
            out.append(f"<{tag}>{''.join(items)}</{tag}>")
            continue
        if line.strip():
            para = [line.strip()]
            i += 1
            while i < len(lines) and lines[i].strip() and not re.match(r"^(#|\||```|\s*([-*]|\d+\.)\s)", lines[i]):
                para.append(lines[i].strip())
                i += 1
            out.append(f"<p>{inline(' '.join(para))}</p>")
            continue
        i += 1
    return title, "\n".join(out)


def main():
    SITE.mkdir(exist_ok=True)
    for src, dst in PAGES.items():
        title, body = render((DOCS / src).read_text(encoding="utf-8"))
        page = ("<!doctype html>\n<html lang=\"fr\"><head><meta charset=\"utf-8\">"
                "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">"
                "<meta name=\"robots\" content=\"noindex\">"
                f"<title>{html.escape(re.sub(r'[`*]', '', title))}</title><style>{CSS}</style></head>"
                f"<body>\n{body}\n</body></html>\n")
        (SITE / dst).write_text(page, encoding="utf-8")
        print(f"{src} -> site/{dst}")


if __name__ == "__main__":
    main()
