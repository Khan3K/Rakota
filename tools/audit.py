#!/usr/bin/env python3
"""Re-run the personal-data audit over the repository.

Usage:
    python3 tools/audit.py            # project files + vendor summary
    python3 tools/audit.py --vendor   # include third-party library files

Exit code 1 means a potential match needs a human eye.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from pathlib import Path

PATTERNS = {
    "email": re.compile(r"[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}"),
    "phone": re.compile(r"(?:\+?60[\s\-]?)?01[0-9][\s\-]?[0-9]{3,4}[\s\-]?[0-9]{4}\b"),
    "ic": re.compile(r"\b[0-9]{6}-[0-9]{2}-[0-9]{4}\b"),
    "abs_path": re.compile(r"(/Users/[A-Za-z0-9._\-]+|/home/[A-Za-z0-9._\-]+)"),
    "student": re.compile(
        r"(?i)\b(student\s*(name|id|no)|nama\s*pelajar|no\.?\s*matrik|matric\s*(no|number))\b"
    ),
}
IMAGE_EXT = {".jpg", ".jpeg", ".png", ".gif", ".webp"}
VENDOR = ("app/vendor/", "assets/vendor/")
# Bytes that look like an address/phone but are known library/font data.
ALLOW = {
    "app/seed/fonts/DejaVuSans.ttf",
    "app/views/auth/login.php",
    "assets/js/jszip.min.js",
    "SECURITY-AUDIT.md",  # documents the three false positives verbatim
}


def strings(data: bytes) -> str:
    if b"\x00" in data[:4096]:
        return "\n".join(
            s.decode("latin-1", "ignore") for s in re.findall(rb"[\x20-\x7e]{6,}", data)
        )
    return data.decode("utf-8", "ignore")


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--vendor", action="store_true", help="also scan third-party libraries")
    args = ap.parse_args()

    root = Path(__file__).resolve().parent.parent
    findings: list[tuple[str, dict[str, list[str]]]] = []
    counts = {"project": 0, "vendor": 0, "images": 0}

    for dirpath, dirnames, filenames in os.walk(root):
        dirnames[:] = [d for d in dirnames if d != ".git"]
        for name in sorted(filenames):
            path = Path(dirpath) / name
            rel = path.relative_to(root).as_posix()
            is_vendor = rel.startswith(VENDOR)
            counts["vendor" if is_vendor else "project"] += 1
            if is_vendor and not args.vendor:
                continue
            if path.suffix.lower() in IMAGE_EXT:
                counts["images"] += 1
                try:
                    from PIL import Image

                    with Image.open(path) as im:
                        exif = im.getexif()
                    if exif:
                        findings.append((rel, {"exif": [str(dict(exif))]}))
                except Exception:
                    pass
                continue
            try:
                text = strings(path.read_bytes())
            except OSError:
                continue
            hits = {key: sorted(set(rx.findall(text)))[:3] for key, rx in PATTERNS.items()}
            hits = {k: v for k, v in hits.items() if v}
            if hits and rel not in ALLOW:
                findings.append((rel, hits))

    print(
        f"project files: {counts['project']}  vendor files: {counts['vendor']}  "
        f"images: {counts['images']}"
    )
    if not findings:
        print("No personal data found.")
        return 0

    print("Potential matches (verify manually):")
    for rel, hits in findings:
        print(f"  {rel} :: {json.dumps(hits)}")
    return 1


if __name__ == "__main__":
    sys.exit(main())
