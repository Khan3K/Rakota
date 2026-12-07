<div align="center">

<img src="docs/rakota-banner.png" alt="Rakota: lecture photos, slides and notes, sorted by subject automatically" width="100%" />

# Rakota

### Lecture photos, slides and notes, sorted by subject, automatically.

**Add your timetable once, then drop in the day's photos, PDFs and slides.<br/>Rakota files each one in the right subject folder using the time it was taken and the text inside it. Anything it isn't sure about waits for you in *Unsorted*.**

[![Live demo](https://img.shields.io/badge/▶_LIVE_DEMO-Open_Rakota-1B5FAE?style=for-the-badge)](https://playful-lightseagreen-elephant-52.hostingersite.com/)

![PHP 8.2+](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-zero_config-003B57?logo=sqlite&logoColor=white)
![Vanilla JS](https://img.shields.io/badge/JavaScript-no_framework-F7DF1E?logo=javascript&logoColor=black)
![OCR in browser](https://img.shields.io/badge/OCR-Tesseract.js_on_device-2ea44f)
![PWA](https://img.shields.io/badge/PWA-installable-5A0FC8)
![EN | BM](https://img.shields.io/badge/Language-English_%7C_Bahasa_Malaysia-orange)
![License MIT](https://img.shields.io/badge/License-MIT-green)

🔗 **https://playful-lightseagreen-elephant-52.hostingersite.com/**

*Built for **ILMUcode: Jom Bina 2026** by Team Rakota, Multimedia University (MMU), Malaysia*

<img src="docs/screenshots/05-review-board.png" alt="Rakota review board: files sorted into subject folders with the reason for each decision" width="900" />

</div>

---

## 📑 Contents

1. [The problem](#-the-problem)
2. [What Rakota does](#-what-rakota-does)
3. [Try it in 60 seconds](#-try-it-in-60-seconds)
4. [Screenshots](#-screenshots)
   - [Phone UI](#-phone-ui)
5. [Features](#-features)
6. [How the sorting works](#-how-the-sorting-works)
7. [Accuracy and benchmark](#-accuracy-and-benchmark)
8. [Architecture](#-architecture)
9. [Data model](#-data-model)
10. [Privacy and security](#-privacy-and-security)
11. [Tech stack](#-tech-stack)
12. [Run it yourself](#-run-it-yourself)
13. [Configuration](#-configuration)
14. [Project layout](#-project-layout)
15. [User testing](#-user-testing)
16. [How Rakota meets the judging criteria](#-how-rakota-meets-the-judging-criteria)
17. [Roadmap](#-roadmap)
18. [Team](#-team)

---

## 😩 The problem

Every university student does this:

- 📸 Photographs slides, whiteboards and handouts in **every class**.
- 📥 Downloads lecture PDFs, `.pptx` slides and past-year papers from many places.
- 📱 Ends the week with **hundreds of files** mixed with selfies, food photos and WhatsApp screenshots.
- 🔍 The night before the exam, spends 30 minutes scrolling for *"that slide from Week 4 of Database Systems"*.

> **Students already have the content. What they lack is the time to organise it.**

| Existing tool | Why it doesn't solve this |
|---|---|
| Phone gallery | Sorts by date only. It knows nothing about your courses. |
| Google Photos / iCloud | Groups by faces and places, not by **subject**. |
| Google Drive / Dropbox | You create every folder and drag every file by hand. |
| Notion / OneNote | Great once notes are typed, but no help with 300 raw photos. |

---

## 💡 What Rakota does

**Rakota knows your timetable, so it knows which class you were in when you took each photo.**

1. **Add your timetable once.** Type it in, import a **screenshot or PDF** of it (read on your device and then shown to you to check), or import an **`.ics` calendar file**.
2. **Drop in your files**: photos, PDFs, slides, Word documents or text files, from your phone, your computer or **Dropbox**.
3. **Rakota sorts them** through a series of checks:
   - 🕒 Photo taken on **Monday at 09:18** while *Data Structures* runs 09:00–11:00, so it goes to **Data Structures**.
   - 📄 No trustworthy time? It **reads the text** and looks for the course code (`CSC2103`) or the course's topic words.
   - 🍜 A selfie or lunch photo taken *during* class goes to **Personal**, never into a course folder.
   - ❓ Not sure? It goes to **Unsorted** and Rakota explains why. **A wrong folder is worse than no folder.**
4. **Check and fix** on the review board. Every file shows *why* it was placed there, and **Rakota learns from your corrections**.
5. **Download your study pack**: one ZIP with a folder per subject, a PDF per subject and folders for each week.

---

## ⚡ Try it in 60 seconds

1. Open **https://playful-lightseagreen-elephant-52.hostingersite.com/**
2. Click **Sign in**, then **Create an account**. It's free and needs only an email address.
3. Create a **New semester**, for example *"Trimester 2, 2026"*.
4. Open **Timetable** and click **Import timetable photo or PDF**, or type your classes into the week grid.
5. Open **Add files** and drop in a few lecture photos or PDFs, or click **Import from Dropbox**.
6. Open **Check folders**: everything is already sorted. Fix anything in **Unsorted** with one click.
7. Click **Export**, then **Download ZIP** to get your study pack.

> 🌐 Use the **BM** button at the top to switch to Bahasa Malaysia.<br/>
> 🌙 Use the moon button for dark mode.<br/>
> 📲 On a phone, use **Add to Home Screen** to install Rakota as an app (PWA).

---

## 📸 Screenshots

> Screenshots use Rakota's built-in **sample semester**: 40 synthetic lecture slides across 5 subjects. They contain no real student data.

| Landing page | Semester and subject folders |
|---|---|
| ![Landing](docs/screenshots/01-landing.png) | ![Semester](docs/screenshots/02-semester-folders.png) |
| **Timetable: import from photo/PDF or drag classes** | **Add files: photos, PDFs, slides, Dropbox** |
| ![Timetable](docs/screenshots/03-timetable.png) | ![Upload](docs/screenshots/04-upload.png) |
| **Review board: "Why this folder?" on every file** | **Needs a quick check: nothing is misfiled silently** |
| ![Review](docs/screenshots/05-review-board.png) | ![Needs review](docs/screenshots/06-needs-review.png) |
| **Study pack: ZIP + PDF per subject** | **Photo calendar** |
| ![Export](docs/screenshots/07-export.png) | ![Calendar](docs/screenshots/08-calendar.png) |
| **Class attendance** | **4K timetable wallpaper studio** |
| ![Attendance](docs/screenshots/09-attendance.png) | ![Wallpaper](docs/screenshots/10-wallpaper-studio.png) |
| **Bahasa Malaysia** | **Privacy page** |
| ![BM](docs/screenshots/11-bahasa-malaysia.png) | ![Privacy](docs/screenshots/12-privacy.png) |

**Real accounts on the live site** (admin console, names and emails blurred, see [User testing](#-user-testing)):

![Rakota admin console: 12 registered accounts, names and emails blurred](docs/screenshots/user-proof-accounts.png)

## 📱 Phone UI

Most students take class photos on their phone, so Rakota is designed for phones first. Every screen works one-handed in the browser, or Rakota can be installed as an app (PWA) with **Add to Home Screen**.

<p align="center"><img src="docs/screenshots/phone-ui-main.png" alt="Rakota on a phone: landing, timetable, semester, review board and study pack" width="100%" /></p>

<p align="center"><img src="docs/screenshots/phone-ui-more.png" alt="More of Rakota on a phone: add files, photo calendar, attendance, wallpaper studio and dark mode" width="100%" /></p>

| Phone feature | What it means for students |
|---|---|
| 📷 **Take a photo** | Opens the phone camera straight from *Add files* |
| 👆 **Touch-friendly** | Big buttons, swipe across the timetable week, select files to move them |
| 🌙 **Dark mode** | One tap, remembered on the device |
| 🌐 **EN / BM** | Switch language from the top bar |
| 📲 **Installable (PWA)** | Opens full screen from the home screen, like a normal app |

---

## ✨ Features

### Sorting
| | Feature | Details |
|---|---|---|
| 🕒 | **Timetable-aware sorting** | Matches each photo's camera (EXIF) time to the week's classes. Handles labs, holidays, timetable changes mid-semester and a grace period around class times. |
| 🧭 | **Timestamp trust levels** | Camera photo = high, edited photo or screenshot = medium, WhatsApp/chat image = low. Times Rakota can't trust are never used for sorting. |
| ⏰ | **Wrong-clock fix** | If a phone's clock or time zone is off, Rakota tests shifts of ±12 hours across the batch and offers to fix them all in one click. |
| 📄 | **Reads the content** | Tesseract.js OCR runs **on your device**. PDF.js reads PDFs. The server extracts text from `.docx`, `.pptx`, `.xlsx`, `.txt`, `.md` and `.csv`. |
| 🔤 | **Course codes and topics** | Finds codes like `CSC2103`. Each course can have topic hints (e.g. *"C++, loops, pointers"*) for matching content. |
| 🍜 | **Personal-photo guard** | Food, friends and selfies (detected from words and from skin/outdoor colour checks) go to **Personal**, even when taken during class. |
| 🧠 | **Learns from you** | Each correction you make becomes a rule for future files in that semester. |
| ♻️ | **Duplicate memory** | Exact and near-duplicate files reuse the earlier decision instantly. |
| 🤖 | **Optional AI reader** | Any OpenAI-compatible text/vision model (e.g. ILMU) can handle handwriting, diagrams and screenshots. It's **off by default**, has budget limits and caches results. |

### Organising and studying
| | Feature | Details |
|---|---|---|
| 🗂️ | **Semesters and folders** | One semester per term, with folders per subject plus *Documents & notes*, *Personal* and *Unsorted*. Create and rename your own folders. |
| ✅ | **Review board** | Counts by sorting method (*By time / By Rakota / Personal / Unsorted*), a **"Why this folder?"** panel with the reason and confidence, drag-to-move, undo/redo, keyboard shortcuts and **search inside photo text**. |
| 🎨 | **Photo editor** | Rotate, crop, brighten and sharpen blurry board photos in the browser. |
| 📦 | **Study pack export** | One ZIP with a folder per subject and week folders inside, plus a **bookmarked PDF per subject**. |
| 📅 | **Photo calendar** | Find files by class or by the day they were taken. |
| 🙋 | **Attendance** | Optional: photos taken during a class can mark you present. You can also mark classes yourself, day by day. |
| 🖼️ | **Wallpaper studio** | Turns your timetable into a 4K phone lock-screen wallpaper (4 styles). |

### Platform
| | Feature | Details |
|---|---|---|
| ☁️ | **Dropbox** | One-click OAuth2 + PKCE (no app secret stored). Browse, import, auto-sync new files while the upload page is open, and sync sorted files back. |
| 🔐 | **Accounts** | Email + password, email confirmation (link or code), "Keep me signed in for 14 days", and one-click account deletion. |
| 🌏 | **Bilingual** | Full English and Bahasa Malaysia language files. |
| 📲 | **PWA** | Installable on Android and iOS home screens. |
| 🛠️ | **Admin console** | Usage stats, users, feedback, AI lab, logs, **accuracy benchmark**, wrong-sort CSV, backups and clean-up tools. |

---

## 🧠 How the sorting works

Rakota uses a **sorting cascade**. Free, fast and certain checks run first. Slower or paid checks run only when needed. Each check must reach a high confidence (0.88–0.99) before it is allowed to choose a course folder.

> **Core rule (from `SortCascade.php`):** *"A wrong auto-sort is worse than Unsorted."*

```mermaid
flowchart TD
    A([📥 New file]) --> P{Personal or generic doc?<br/>food · selfie · receipt · invoice<br/>skin / outdoor colours}
    P -- Yes --> PB[🍜 Personal / 📄 Documents]
    P -- No --> L0{L0 · Memory<br/>exact or near duplicate?<br/>rule learned from your corrections?}
    L0 -- Yes --> OK0[✅ Reuse earlier decision<br/>conf 0.95–0.99]
    L0 -- No --> L1{L1 · Time<br/>trusted camera time<br/>inside a timetable slot?}
    L1 -- Yes --> OK1[✅ That class's folder<br/>conf 0.95]
    L1 -- No --> L2{L2 · Text<br/>OCR / PDF / DOCX / PPTX}
    L2 -- One course code --> OK2[✅ Course folder · conf 0.97]
    L2 -- Course name + topic words --> OK2b[✅ Course folder · conf 0.88–0.94]
    L2 -- Several codes /<br/>looks like a timetable /<br/>course not in timetable --> U
    L2 -- Not enough signal --> AIQ{AI enabled?}
    AIQ -- Yes --> L3[L3 · Cheap text AI<br/>cached by text hash]
    L3 -- Confident --> OK3[✅ Course folder]
    L3 -- Unsure --> L4[L4 · Vision AI<br/>handwriting · diagrams<br/>daily budget cap]
    L4 -- Confident --> OK4[✅ Course folder]
    L4 -- Unsure --> U
    AIQ -- No --> U[❓ L5 · Unsorted<br/>with the reason shown]
    U --> R[👤 Student picks a folder]
    R --> LEARN[(🧠 learned_rules<br/>next time this sorts itself)]

    style OK0 fill:#d4f8d4,stroke:#2ea44f
    style OK1 fill:#d4f8d4,stroke:#2ea44f
    style OK2 fill:#d4f8d4,stroke:#2ea44f
    style OK2b fill:#d4f8d4,stroke:#2ea44f
    style OK3 fill:#d4f8d4,stroke:#2ea44f
    style OK4 fill:#d4f8d4,stroke:#2ea44f
    style U fill:#fff3cd,stroke:#e0a800
    style PB fill:#e8e8f8,stroke:#6a5acd
```

### How much Rakota trusts a timestamp

```mermaid
flowchart LR
    S[File arrives] --> K{Where did it come from?}
    K -- Camera photo<br/>EXIF make/model --> H[🟢 HIGH<br/>used for sorting]
    K -- Edited photo<br/>or screenshot with time in name --> M[🟡 MEDIUM<br/>used, with care]
    K -- Document with date in name --> M
    K -- WhatsApp / chat image --> LO[🔴 LOW<br/>time ignored, read content]
    K -- Nothing usable --> N[⚪ NONE<br/>read content]
```

### Example decisions (shown to the student in "Why this folder?")

| File | Decision | Reason shown |
|---|---|---|
| `IMG_2041.jpg`, camera, Mon 09:18 | **Data Structures** · L1 · 0.95 | *Taken during a timetable slot (EXIF camera time).* |
| `Lecture7.pdf` containing "CSC2201" | **Database Systems** · L2 · 0.97 | *Course code in the file text.* |
| `IMG_2050.jpg`, nasi lemak at 10:05 | **Personal** · 0.92 | *Personal-looking photo (food, friends or selfie).* |
| Slide mentioning CSC2103 *and* CSC2301 | **Unsorted** | *Several course codes are visible; this is ambiguous.* |
| Same photo uploaded twice | Same folder · L0 · 0.99 | *Same file as photo #12; reused that decision.* |

---

## 📊 Accuracy and benchmark

Rakota includes a repeatable benchmark: `php app/bin/benchmark.php`, also at **Admin → Benchmark**. It runs against 40 bundled synthetic lecture slides (28 timed slides, 6 that need content reading, 3 personal photos and 3 ambiguous files).

**Result with the free timetable rule alone (no AI):**

| Files | ✅ Correct | ❌ Wrong | ❓ Sent to review | Speed |
|---|---|---|---|---|
| 40 | **34 (85%)** | **0 (0%)** | 6 (15%) | **< 1 ms per file** |

**Zero wrong folders.** Every file the time rule couldn't place safely went to review instead of being guessed. The text and AI layers handle the rest, and wrong sorts that students correct can be exported (`/admin/wrong-sorts.csv`) to tune the rules.

---

## 🏗️ Architecture

The heavy and private work happens **on the student's device**: reading EXIF, OCR, reading PDFs and compressing images. The PHP server stores compressed copies, runs the sorting cascade and builds the exports. That keeps hosting cheap, works on ordinary shared hosting and keeps personal data off third-party services.

```mermaid
flowchart LR
    subgraph Device["📱 Student's browser (vanilla JS, PWA)"]
        UI[UI · EN / BM · light / dark]
        EXIF[exifr<br/>capture time]
        OCR[Tesseract.js WASM<br/>on-device OCR]
        PDFJS[PDF.js<br/>PDF text + timetable import]
        CMP[Compress images +<br/>remove GPS]
        ED[Photo editor]
    end

    subgraph Server["🖥️ PHP 8.2 on Hostinger · no framework"]
        R[Router + CSRF + CSP]
        AUTH[AuthService<br/>email confirmation · sessions]
        UP[UploadService<br/>FileGuard: MIME + magic bytes]
        CAS[SortCascade<br/>L0 → L1 → L2]
        AIS[AiService<br/>L3 text · L4 vision]
        DOC[DocumentText<br/>pdfparser · docx · pptx]
        EXP[ExportService<br/>ZIP + FPDF bookmarked PDFs]
        TT[TimetableService<br/>OCR import · ICS]
        DB[(SQLite)]
        FS[(storage/<br/>outside web root)]
    end

    DBX[(☁️ Dropbox<br/>OAuth2 + PKCE)]
    AI[(🤖 Optional<br/>OpenAI-compatible model<br/>e.g. ILMU)]

    UI --> EXIF & OCR & PDFJS & CMP
    CMP --> UP
    OCR --> CAS
    UI <--> R
    R --> AUTH & UP & TT & EXP
    UP --> DOC --> CAS
    CAS -. only if unsure .-> AIS -.-> AI
    CAS --> DB
    UP --> FS
    EXP --> FS
    DBX <--> UP
```

### Upload → sort → export

```mermaid
sequenceDiagram
    autonumber
    actor S as Student
    participant B as Browser
    participant P as PHP server
    participant D as SQLite
    participant X as Dropbox

    S->>B: Import timetable (photo / PDF / .ics)
    B->>B: OCR / PDF.js reads the classes
    B->>S: Review screen: confirm subjects & times
    S->>P: Save timetable
    P->>D: subjects, slots, timetable_versions

    alt From phone / computer
        S->>B: Pick photos, PDFs, slides
        B->>B: Read EXIF time, compress, remove GPS, OCR
    else From Dropbox
        S->>P: Connect (OAuth2 + PKCE)
        P->>X: Browse / import / watch
        X-->>P: Files
    end

    B->>P: Upload file + capture time + OCR text
    P->>P: FileGuard checks type & size
    P->>P: SortCascade: Personal → L0 → L1 → L2 (→ L3/L4)
    P->>D: photos + sort_decisions (layer, confidence, reason)
    P-->>B: Review board with "Why this folder?"

    S->>P: Move a wrong file
    P->>D: sort_corrections + learned_rules
    S->>P: Export
    P-->>S: 📦 ZIP (subject / week folders) + 📄 PDF per subject
```

### A week with Rakota

```mermaid
journey
    title A student's week with Rakota
    section Start of semester
      Create semester: 5: Student
      Import timetable screenshot: 5: Student, Rakota
      Confirm subjects: 4: Student
    section Every class
      Snap slides and whiteboard: 5: Student
      Download lecture PDFs: 4: Student
      Upload or Dropbox sync: 5: Student, Rakota
    section Before the exam
      Fix the few Unsorted files: 4: Student
      Download study pack: 5: Student, Rakota
      Revise from clean subject PDFs: 5: Student
```

---

## 🗂️ Data model

These are the core tables, from `app/migrations/*.sql` (28 ordered SQLite migrations).

```mermaid
erDiagram
    users ||--o{ sessions : "owns (semesters)"
    users ||--o| dropbox_accounts : connects
    sessions ||--o{ subjects : has
    sessions ||--o{ timetable_versions : has
    timetable_versions ||--o{ slots : contains
    subjects ||--o{ slots : "scheduled in"
    sessions ||--o{ photos : holds
    subjects |o--o{ photos : "sorted into"
    photos ||--o{ sort_decisions : "explained by"
    photos ||--o| photo_text : "OCR text"
    sessions ||--o{ learned_rules : learns
    sessions ||--o{ sort_corrections : records
    sessions ||--o{ attendance : tracks
    sessions ||--o{ exports : builds

    photos {
        int id
        text sha1 "duplicate detection"
        int taken_utc
        text time_trust "high/medium/low/none"
        text source_kind "camera/screenshot/messaging/document"
        text bucket "subject/personal/documents/review"
        real confidence
        text reasons_json
        real blur_score
    }
    sort_decisions {
        text layer "L0..L5"
        text bucket
        real confidence
        text reason
    }
    learned_rules {
        text kind
        text pattern
        int weight
    }
    subjects {
        text name
        text code
        text topics "topic hints"
    }
    slots {
        int weekday
        int start_min
        int end_min
    }
```

---

## 🔒 Privacy and security

Student notes are personal, so privacy is built into the design.

| Protection | How |
|---|---|
| 📍 **No location data** | GPS is removed on the device before upload. |
| 🗜️ **Compressed copies only** | Originals stay on your phone. Rakota never edits your gallery. |
| 🗑️ **Automatic expiry** | Files expire automatically (configurable: `SEMESTER_RETENTION_DAYS`, default 30). Delete a semester or your account at any time. |
| 🧠 **OCR on your device** | Tesseract.js runs in the browser. AI is **off by default**; when on, the API key stays on the server and budgets cap its use. |
| 🛡️ **Web security** | CSRF tokens, a strict Content-Security-Policy, `X-Content-Type-Options: nosniff`, uploads checked by MIME type **and** magic bytes, and files stored outside the web root and served through a controller. |
| 🔐 **Accounts** | `password_hash` passwords, email confirmation, rate-limited sign-in with **hashed IPs**, and admin protected by a password hash plus an optional IP allowlist. |
| ☁️ **Dropbox** | OAuth2 + PKCE, so no client secret is stored and Rakota never sees your Dropbox password. |
| 🚫 **No tracking** | No analytics and no third-party trackers. |
| 🧾 **Audited repo** | Every tracked file was scanned for personal data. See [SECURITY-AUDIT.md](SECURITY-AUDIT.md). A pre-commit hook blocks runtime data from being committed. |

---

## 🛠️ Tech stack

| Layer | Technology | Why |
|---|---|---|
| Backend | **PHP 8.2+**, no framework | Runs on any cheap shared host, with no build step |
| Database | **SQLite** (auto-migrated) | No database server to set up |
| Frontend | **Vanilla JS**, CSS, IBM Plex fonts | Fast on low-end phones |
| OCR | **Tesseract.js** (WASM, SIMD-LSTM) | On-device, free, private |
| PDF reading | **PDF.js** (browser), **smalot/pdfparser** (server) | Timetable import and document text |
| EXIF | **exifr** | Accurate capture time |
| Export | **FPDF** + PHP `ZipArchive`, **JSZip** | Bookmarked subject PDFs and ZIPs |
| Cloud | **Dropbox API** (OAuth2 + PKCE) | One-click import and sync |
| AI (optional) | Any **OpenAI-compatible** endpoint (e.g. **ILMU**), with free-model fallbacks | Handwriting, diagrams, screenshots |
| Hosting | **Hostinger** (Apache + `.htaccess`) | Live demo |
| Tests | PHPUnit 11 + benchmark script | Repeatable accuracy |

---

## 💻 Run it yourself

**Requirements:** PHP **8.2+** with `pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `curl` and `zip`; Composer 2; a writable `storage/` directory.

```bash
git clone https://github.com/<you>/rakota.git
cd rakota

cp .env.example .env
composer install --working-dir=app --no-dev --optimize-autoloader

# Generate your own secrets:
php -r "echo 'IP_HASH_SALT=' . bin2hex(random_bytes(32)) . PHP_EOL;"
php app/bin/make-admin-hash.php   # paste ADMIN_PASSWORD_HASH into .env

# The SQLite database and tables are created automatically on the first request.
php -S 127.0.0.1:8000 router.php
```

Open <http://127.0.0.1:8000>, create an account and start a semester.

- **Sample semester** (40 synthetic slides, 5 subjects): `POST /api/session/sample` while signed in. The screenshots above use it.
- **Benchmark:** `php app/bin/benchmark.php`
- **Admin console:** <http://127.0.0.1:8000/admin> (only if `ADMIN_PASSWORD_HASH` is set)

### Shared hosting (Apache, e.g. Hostinger)

Point the document root at the repository root. The bundled `.htaccess` blocks `app/`, `storage/`, dotfiles and logs, and `storage/.htaccess` denies everything as a second layer.

---

## ⚙️ Configuration

All configuration lives in `.env`, which is git-ignored. See `.env.example` for the full list.

| Key | Purpose |
| --- | --- |
| `APP_URL` | Public base URL, used for confirmation links and OAuth redirects. |
| `APP_ENV` | `production` or `development`. |
| `AI_ENABLED` | Set to `1` to enable the optional AI layers (L3/L4). |
| `ILMU_BASE_URL` / `ILMU_API_KEY` | OpenAI-compatible endpoint and key. |
| `ILMU_VISION_MODEL` / `ILMU_TEXT_MODEL` / `ILMU_FALLBACK_MODEL` | Model IDs. |
| `AI_BUDGET_*` | Per-session, per-IP-per-hour and daily AI call caps. |
| `HEALTH_KEY` | Secret for `/health?key=...`. Leave empty to disable. |
| `IP_HASH_SALT` | Salt for hashed client IPs in rate limiting. |
| `ADMIN_PASSWORD_HASH` | `password_hash()` output from `app/bin/make-admin-hash.php`. |
| `ADMIN_IP_ALLOWLIST` | Optional comma-separated IPs/CIDRs allowed to reach `/admin`. |
| `DROPBOX_APP_KEY` | Dropbox OAuth client ID (PKCE, no secret). |
| `SMTP_*` | Optional SMTP for confirmation emails. |
| `MAX_UPLOAD_MB`, `MAX_PHOTOS_PER_SESSION` | Upload limits. |
| `DEFAULT_GRACE_MIN` | Minutes before/after a class that still count as that class (default 10). |
| `SESSION_RETENTION_HOURS`, `SEMESTER_RETENTION_DAYS` | How long uploads are kept. |

---

## 📁 Project layout

```
index.php              front controller
router.php             dev-server router
app/bootstrap.php      config, DB, services, routes
app/routes.php         HTTP routes
app/src/Domain/        Sort (Sorter, TimestampTrust, ClockShiftDetector…), Files, Image, Timetable (ICS)
app/src/Services/      SortCascade, AiService, UploadService, ImportService, ExportService, Attendance…
app/src/Infra/         Db, Files (DocumentText, FileStore), Pdf, Dbx (Dropbox), Ilmu (AI client), Mail, Wall
app/src/Http/          Router, Request/Response, controllers
app/migrations/        28 ordered SQLite migrations
app/views/             PHP templates
app/lang/              en.php, ms.php
app/seed/              synthetic demo slides + fonts
app/bin/               benchmark, sample generator, admin hash
assets/                CSS, JS, fonts, icons, vendored Tesseract.js + PDF.js
docs/screenshots/      README images
storage/               runtime only (db, logs, sessions, exports), never public
```

---

## 🧪 User testing

A short live test with MMU students to check that Rakota solves a real problem.

### How we tested

| | |
|---|---|
| **When** | 7 December 2026, one 1-hour session |
| **Who** | 10 MMU students |
| **What they did** | Opened the live site, created an account, loaded the sample semester (or their own photos), checked the review board and downloaded the study pack |
| **How we measured** | We asked each student whether they found Rakota useful and would use it; the in-app feedback box (`/api/feedback`) is available for ratings and comments |

### Question asked

Did you find Rakota useful, and would you use it for your own class files?

### Results

> _Reported by Team Rakota from the 1-hour test session on 7 December 2026._

| Measure | Result |
|---|---|
| Students tested | **10** |
| Found it useful and would use it | **8 of 10 (80%)** |

**What this tells us:** 8 of 10 students found Rakota useful for organising their class files.

### Accounts on the live site

Screenshot from the Rakota admin console (**Admin → Accounts**), taken on 8 December 2026. Every number below can be checked in the screenshot.

| Measure | Result |
|---|---|
| Registered accounts | **12** (includes our own team and test accounts, such as the judge login) |
| Sign-up dates | 6, 7 and 8 December 2026 |
| Account status | **12 of 12 active** |

![Rakota admin console: 12 registered accounts, personal details blurred](docs/screenshots/user-proof-accounts.png)

*Names, emails, Dropbox accounts and semester counts are blurred to protect users' privacy.*

---

## 🏆 How Rakota meets the judging criteria

| Criterion | Weight | Evidence |
|---|---|---|
| **Working product** | 40% | **Live** at the link above. Full flow: account → semester → timetable import → upload/Dropbox → automatic sorting → review → ZIP/PDF export. 28 migrations, admin console, repeatable benchmark, security audit. |
| **Real-world usefulness** | 30% | Tested live with MMU students: 8 of 10 would use it, and 12 accounts are registered on the live site (see [User testing](#-user-testing)). Solves a weekly problem for **every student**. Built around Malaysian university timetables and course codes, bilingual EN/BM, works on cheap phones, and adds attendance, a photo calendar and timetable wallpapers students actually use. |
| **Creativity** | 20% | Uses **your timetable as the main AI signal**, which no gallery app does. A cost-aware cascade (memory → time → text → AI) that **learns from corrections**, fixes wrong phone clocks automatically and explains every decision. |
| **Demo** | 10% | A 60-second story: a messy camera roll goes in, it sorts itself, you fix one file, and you download clean subject PDFs. The sample semester makes it repeatable. |

**Who benefits:** 🎓 students (less time searching, more time revising) · 👩‍🏫 lecturers (students arrive organised) · 🏫 universities (a free, private study tool with no per-student AI cost).

---

## 🗺️ Roadmap

- [x] Timetable-based sorting with timestamp trust and wrong-clock fix
- [x] Timetable import from photo, PDF and `.ics`
- [x] Content reading: OCR, PDF, DOCX, PPTX, XLSX, TXT
- [x] Learns from corrections; duplicate memory
- [x] Optional AI layers with budgets and caching
- [x] Dropbox import, live sync and sync-out
- [x] ZIP + bookmarked PDF export, calendar, attendance, wallpapers
- [x] English and Bahasa Malaysia, PWA, dark mode
- [ ] 🔍 Full-text search across every semester
- [ ] 🤝 Share a subject folder with classmates
- [ ] 🏫 Direct import from university timetable portals (MMU CLiC and others)
- [ ] ☁️ Google Drive and OneDrive import
- [ ] 📴 Offline upload queue

---

## 👥 Team

**Team Rakota, Multimedia University (MMU), Malaysia**

| Name | Role |
|---|---|
| **Khan Shams Faiaz** | Team leader |
| **Chua Yi Xin** | Member |
| **Mano Giva** | Member |

---

## 📜 License

MIT. See [LICENSE](LICENSE). Security reports: see [SECURITY.md](SECURITY.md).

<div align="center">

### 📚 Stop scrolling. Start studying.

**[▶ Try Rakota now](https://playful-lightseagreen-elephant-52.hostingersite.com/)**

*Made at MMU for ILMUcode: Jom Bina 2026*

</div>
