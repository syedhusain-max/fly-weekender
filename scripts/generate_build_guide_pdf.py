#!/usr/bin/env python3
"""Generate a cleanly formatted Build Guide PDF from docs/build-journal.md."""

from __future__ import annotations

import html
import os
import re
import sys
from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import mm
from reportlab.pdfgen import canvas
from reportlab.platypus import (
    HRFlowable,
    Paragraph,
    Preformatted,
    SimpleDocTemplate,
    Spacer,
    Table,
    TableStyle,
)

ROOT = Path(__file__).resolve().parent.parent
JOURNAL_PATH = ROOT / "docs" / "build-journal.md"
OUTPUT_PDF = ROOT / "docs" / "fly-weekender-build-guide.pdf"

NAVY = colors.HexColor("#0F172A")
INDIGO = colors.HexColor("#3730A3")
BLUE_ACCENT = colors.HexColor("#2563EB")
SLATE_TEXT = colors.HexColor("#1E293B")
MUTED_TEXT = colors.HexColor("#64748B")
CODE_BG = colors.HexColor("#F1F5F9")
CODE_BORDER = colors.HexColor("#CBD5E1")
QUOTE_BG = colors.HexColor("#EEF2FF")
TABLE_HEADER_BG = colors.HexColor("#1E293B")
TABLE_ALT_BG = colors.HexColor("#F8FAFC")
BORDER_GRAY = colors.HexColor("#E2E8F0")


class NumberedCanvas(canvas.Canvas):
    """Canvas that renders Page X of Y footer and subtle running header."""

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self._saved_page_states = []

    def showPage(self):
        self._saved_page_states.append(dict(self.__dict__))
        self._startPage()

    def save(self):
        total_pages = len(self._saved_page_states)
        for state in self._saved_page_states:
            self.__dict__.update(state)
            self._draw_chrome(total_pages)
            super().showPage()
        super().save()

    def _draw_chrome(self, total_pages: int):
        page_num = self._pageNumber
        width, height = A4

        self.saveState()
        # Top subtle header on pages 2+
        if page_num > 1:
            self.setStrokeColor(BORDER_GRAY)
            self.setLineWidth(0.5)
            self.line(18 * mm, height - 14 * mm, width - 18 * mm, height - 14 * mm)
            self.setFont("Helvetica", 8)
            self.setFillColor(MUTED_TEXT)
            self.drawString(18 * mm, height - 11.5 * mm, "Fly-Weekender  •  Step-by-Step Build Guide")
            self.drawRightString(width - 18 * mm, height - 11.5 * mm, "Laravel 13 + AI FDE Playbook")

        # Bottom footer on all pages
        self.setStrokeColor(BORDER_GRAY)
        self.setLineWidth(0.5)
        self.line(18 * mm, 14 * mm, width - 18 * mm, 14 * mm)
        self.setFont("Helvetica", 8)
        self.setFillColor(MUTED_TEXT)
        self.drawString(18 * mm, 9.5 * mm, "Generated live alongside development  |  docs/build-journal.md")
        self.drawRightString(width - 18 * mm, 9.5 * mm, f"Page {page_num} of {total_pages}")
        self.restoreState()


def format_inline(text: str) -> str:
    """Escape XML entities and render **bold** and `inline code` safely."""
    escaped = html.escape(text, quote=False)

    # Convert inline code first using placeholders so bold inside code isn't altered
    code_tokens: list[str] = []

    def _replace_code(match: re.Match) -> str:
        inner = match.group(1)
        token = f"@@CODE{len(code_tokens)}@@"
        code_tokens.append(f'<font name="Courier" size="8.5" color="#0F172A"><b>{inner}</b></font>')
        return token

    escaped = re.sub(r"`([^`]+)`", _replace_code, escaped)
    escaped = re.sub(r"\*\*([^*]+)\*\*", r"<b>\1</b>", escaped)
    escaped = re.sub(r"\*([^*]+)\*", r"<i>\1</i>", escaped)

    for idx, replacement in enumerate(code_tokens):
        escaped = escaped.replace(f"@@CODE{idx}@@", replacement)

    return escaped


def wrap_code_lines(lines: list[str], max_chars: int = 86) -> str:
    """Soft-wrap long code lines so Preformatted never overflows the page."""
    wrapped: list[str] = []
    for line in lines:
        if len(line) <= max_chars:
            wrapped.append(line)
        else:
            remaining = line
            while len(remaining) > max_chars:
                wrapped.append(remaining[:max_chars])
                remaining = "  " + remaining[max_chars:]
            if remaining:
                wrapped.append(remaining)
    return "\n".join(wrapped)


def build_styles():
    base = getSampleStyleSheet()
    return {
        "title": ParagraphStyle(
            "DocTitle",
            parent=base["Title"],
            fontName="Helvetica-Bold",
            fontSize=20,
            leading=25,
            textColor=colors.white,
            alignment=TA_LEFT,
            spaceAfter=4,
        ),
        "subtitle": ParagraphStyle(
            "DocSubtitle",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=10,
            leading=14,
            textColor=colors.HexColor("#CBD5E1"),
            alignment=TA_LEFT,
        ),
        "h2": ParagraphStyle(
            "SectionH2",
            parent=base["Heading2"],
            fontName="Helvetica-Bold",
            fontSize=13.5,
            leading=18,
            textColor=NAVY,
            spaceBefore=14,
            spaceAfter=5,
            keepWithNext=True,
        ),
        "h3": ParagraphStyle(
            "SectionH3",
            parent=base["Heading3"],
            fontName="Helvetica-Bold",
            fontSize=10.5,
            leading=14,
            textColor=INDIGO,
            spaceBefore=8,
            spaceAfter=3,
            keepWithNext=True,
        ),
        "body": ParagraphStyle(
            "Body",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=9.5,
            leading=14,
            textColor=SLATE_TEXT,
            spaceAfter=5,
        ),
        "bullet": ParagraphStyle(
            "Bullet",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=9.3,
            leading=13.5,
            textColor=SLATE_TEXT,
            leftIndent=14,
            firstLineIndent=-9,
            spaceAfter=3,
        ),
        "quote": ParagraphStyle(
            "Quote",
            parent=base["Normal"],
            fontName="Helvetica-Oblique",
            fontSize=9.2,
            leading=13.5,
            textColor=INDIGO,
        ),
        "code": ParagraphStyle(
            "CodeBlock",
            fontName="Courier",
            fontSize=8,
            leading=11,
            textColor=NAVY,
        ),
        "table_hdr": ParagraphStyle(
            "TableHeader",
            fontName="Helvetica-Bold",
            fontSize=8.5,
            leading=11,
            textColor=colors.white,
        ),
        "table_cell": ParagraphStyle(
            "TableCell",
            fontName="Helvetica",
            fontSize=8.3,
            leading=11.5,
            textColor=SLATE_TEXT,
        ),
    }


def parse_markdown_to_flowables(md_text: str) -> list:
    styles = build_styles()
    flowables: list = []
    lines = md_text.splitlines()
    i = 0
    banner_rendered = False

    while i < len(lines):
        line = lines[i]
        stripped = line.strip()

        if not stripped:
            i += 1
            continue

        # Horizontal rule
        if stripped in ("---", "***"):
            flowables.append(Spacer(1, 4))
            flowables.append(HRFlowable(width="100%", thickness=0.6, color=BORDER_GRAY, spaceAfter=6))
            i += 1
            continue

        # Fenced code block
        if stripped.startswith("```"):
            code_lines = []
            i += 1
            while i < len(lines) and not lines[i].strip().startswith("```"):
                code_lines.append(lines[i])
                i += 1
            i += 1  # consume closing ```
            pre = Preformatted(wrap_code_lines(code_lines), styles["code"])
            box = Table([[pre]], colWidths=[174 * mm])
            box.setStyle(
                TableStyle(
                    [
                        ("BACKGROUND", (0, 0), (-1, -1), CODE_BG),
                        ("BOX", (0, 0), (-1, -1), 0.6, CODE_BORDER),
                        ("LEFTPADDING", (0, 0), (-1, -1), 8),
                        ("RIGHTPADDING", (0, 0), (-1, -1), 8),
                        ("TOPPADDING", (0, 0), (-1, -1), 6),
                        ("BOTTOMPADDING", (0, 0), (-1, -1), 6),
                    ]
                )
            )
            flowables.append(Spacer(1, 2))
            flowables.append(box)
            flowables.append(Spacer(1, 6))
            continue

        # H1 -> Cover banner on first occurrence
        if line.startswith("# "):
            title_text = line[2:].strip()
            subtitle_text = "Laravel 13 · Blade + Tailwind + Alpine.js · Gemini + Travelpayouts · FDE Playbook"
            # Check if next non-empty line is a blockquote subtitle
            if not banner_rendered:
                banner_rendered = True
                banner = Table(
                    [
                        [Paragraph(format_inline(title_text), styles["title"])],
                        [Paragraph(html.escape(subtitle_text), styles["subtitle"])],
                    ],
                    colWidths=[174 * mm],
                )
                banner.setStyle(
                    TableStyle(
                        [
                            ("BACKGROUND", (0, 0), (-1, -1), NAVY),
                            ("LEFTPADDING", (0, 0), (-1, -1), 14),
                            ("RIGHTPADDING", (0, 0), (-1, -1), 14),
                            ("TOPPADDING", (0, 0), (0, 0), 14),
                            ("BOTTOMPADDING", (0, 0), (0, 0), 2),
                            ("TOPPADDING", (0, 1), (0, 1), 0),
                            ("BOTTOMPADDING", (0, 1), (0, 1), 12),
                        ]
                    )
                )
                flowables.append(banner)
                flowables.append(Spacer(1, 10))
            else:
                flowables.append(Paragraph(format_inline(title_text), styles["h2"]))
            i += 1
            continue

        # H2
        if line.startswith("## "):
            flowables.append(Paragraph(format_inline(line[3:].strip()), styles["h2"]))
            flowables.append(HRFlowable(width="100%", thickness=0.8, color=BLUE_ACCENT, spaceAfter=5))
            i += 1
            continue

        # H3
        if line.startswith("### "):
            flowables.append(Paragraph(format_inline(line[4:].strip()), styles["h3"]))
            i += 1
            continue

        # Blockquote
        if stripped.startswith(">"):
            quote_lines = []
            while i < len(lines) and lines[i].strip().startswith(">"):
                quote_lines.append(lines[i].strip().lstrip(">").strip())
                i += 1
            q_para = Paragraph(format_inline(" ".join(quote_lines)), styles["quote"])
            q_table = Table([[q_para]], colWidths=[174 * mm])
            q_table.setStyle(
                TableStyle(
                    [
                        ("BACKGROUND", (0, 0), (-1, -1), QUOTE_BG),
                        ("LINEBEFORE", (0, 0), (0, -1), 3, BLUE_ACCENT),
                        ("LEFTPADDING", (0, 0), (-1, -1), 10),
                        ("RIGHTPADDING", (0, 0), (-1, -1), 8),
                        ("TOPPADDING", (0, 0), (-1, -1), 6),
                        ("BOTTOMPADDING", (0, 0), (-1, -1), 6),
                    ]
                )
            )
            flowables.append(Spacer(1, 2))
            flowables.append(q_table)
            flowables.append(Spacer(1, 6))
            continue

        # Markdown Table
        if stripped.startswith("|") and i + 1 < len(lines) and re.match(r"^\|[\s:\-|]+\|$", lines[i + 1].strip()):
            raw_rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                raw_rows.append(lines[i].strip())
                i += 1
            if len(raw_rows) >= 2:
                headers = [c.strip() for c in raw_rows[0].strip("|").split("|")]
                data_rows = []
                for r in raw_rows[2:]:
                    cols = [c.strip() for c in r.strip("|").split("|")]
                    while len(cols) < len(headers):
                        cols.append("")
                    data_rows.append(cols[: len(headers)])

                table_data = [[Paragraph(format_inline(h), styles["table_hdr"]) for h in headers]]
                for r in data_rows:
                    table_data.append([Paragraph(format_inline(c), styles["table_cell"]) for c in r])

                col_count = max(1, len(headers))
                col_width = (174 * mm) / col_count
                tbl = Table(table_data, colWidths=[col_width] * col_count, repeatRows=1)
                tbl.setStyle(
                    TableStyle(
                        [
                            ("BACKGROUND", (0, 0), (-1, 0), TABLE_HEADER_BG),
                            ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, TABLE_ALT_BG]),
                            ("GRID", (0, 0), (-1, -1), 0.4, BORDER_GRAY),
                            ("VALIGN", (0, 0), (-1, -1), "TOP"),
                            ("LEFTPADDING", (0, 0), (-1, -1), 6),
                            ("RIGHTPADDING", (0, 0), (-1, -1), 6),
                            ("TOPPADDING", (0, 0), (-1, -1), 5),
                            ("BOTTOMPADDING", (0, 0), (-1, -1), 5),
                        ]
                    )
                )
                flowables.append(Spacer(1, 3))
                flowables.append(tbl)
                flowables.append(Spacer(1, 7))
            continue

        # Bullet list
        if stripped.startswith("- ") or stripped.startswith("* "):
            text = stripped[2:].strip()
            flowables.append(Paragraph(f"&bull;&nbsp; {format_inline(text)}", styles["bullet"]))
            i += 1
            continue

        # Numbered list
        num_match = re.match(r"^(\d+)\.\s+(.*)$", stripped)
        if num_match:
            num, text = num_match.groups()
            flowables.append(Paragraph(f"<b>{num}.</b> {format_inline(text)}", styles["bullet"]))
            i += 1
            continue

        # Regular paragraph (merge consecutive plain lines)
        para_lines = [stripped]
        i += 1
        while i < len(lines):
            nxt = lines[i].strip()
            if (
                not nxt
                or nxt.startswith(("#", ">", "```", "|", "- ", "* ", "---", "***"))
                or re.match(r"^\d+\.\s+", nxt)
            ):
                break
            para_lines.append(nxt)
            i += 1
        flowables.append(Paragraph(format_inline(" ".join(para_lines)), styles["body"]))

    return flowables


def main() -> int:
    if not JOURNAL_PATH.exists():
        print(f"Missing build journal at {JOURNAL_PATH}", file=sys.stderr)
        return 1

    md_text = JOURNAL_PATH.read_text(encoding="utf-8")
    flowables = parse_markdown_to_flowables(md_text)

    OUTPUT_PDF.parent.mkdir(parents=True, exist_ok=True)
    doc = SimpleDocTemplate(
        str(OUTPUT_PDF),
        pagesize=A4,
        leftMargin=18 * mm,
        rightMargin=18 * mm,
        topMargin=20 * mm,
        bottomMargin=20 * mm,
        title="Fly-Weekender — Step-by-Step Build Guide",
        author="Antigravity Engineering Build Log",
    )
    doc.build(flowables, canvasmaker=NumberedCanvas)
    print(f"Generated {OUTPUT_PDF} ({OUTPUT_PDF.stat().st_size} bytes)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

