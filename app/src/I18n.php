<?php
declare(strict_types=1);

namespace Ilmu;

final class I18n
{
    private static string $locale = 'en';
    /** @var array<string,array<string,string>> */
    private static array $strings = [];

    public static function boot(string $locale, string $langDir): void
    {
        self::$locale = in_array($locale, ['en', 'ms'], true) ? $locale : 'en';
        foreach (['en', 'ms'] as $lang) {
            $file = $langDir . '/' . $lang . '.php';
            self::$strings[$lang] = is_file($file) ? (require $file) : [];
        }
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function get(string $key, array $params = []): string
    {
        $text = self::$strings[self::$locale][$key] ?? self::$strings['en'][$key] ?? $key;
        foreach ($params as $k => $v) {
            $text = str_replace('{' . $k . '}', (string) $v, $text);
        }
        return $text;
    }

    /** Translate hardcoded visible English in a rendered view for BM mode. */
    public static function translateMarkup(string $html): string
    {
        if (self::$locale !== 'ms' || $html === '') {
            return $html;
        }
        $exact = self::msExact();
        $phrases = self::msPhrases();
        $parts = preg_split('/(<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        foreach ($parts as $i => $part) {
            if (preg_match('/^\s*<(script|style)\b/i', $part)) {
                continue;
            }
            $part = preg_replace_callback('/>([^<>]+)</u', static function (array $m) use ($exact, $phrases): string {
                $text = $m[1];
                $trim = trim($text);
                if ($trim === '') {
                    return '>' . $text . '<';
                }
                if (isset($exact[$trim])) {
                    $new = $exact[$trim];
                } else {
                    $new = strtr($trim, $phrases);
                }
                if ($new !== $trim) {
                    $text = preg_replace('/' . preg_quote($trim, '/') . '/u', $new, $text, 1);
                } else {
                    $text = preg_replace('/\b(\d+)\s+files?\b/u', '$1 fail', $text);
                    $text = preg_replace('/\b(\d+)\s+subjects?\b/u', '$1 subjek', $text);
                    $text = preg_replace('/\b(\d+)\s+classes?\b/u', '$1 kelas', $text);
                    $text = preg_replace('/\bWeek\s+(\d+)/u', 'Minggu $1', $text);
                    $text = preg_replace('/\b(\d+)\s+shown\b/u', '$1 dipaparkan', $text);
                }
                return '>' . $text . '<';
            }, $part) ?? $part;
            $part = preg_replace_callback('/\b(placeholder|title|aria-label|alt)="([^"]*)"/iu', static function (array $m) use ($exact, $phrases): string {
                $v = html_entity_decode($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $new = $exact[trim($v)] ?? strtr(trim($v), $phrases);
                return $m[1] . '="' . htmlspecialchars($new, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }, $part) ?? $part;
            $parts[$i] = $part;
        }
        return implode('', $parts);
    }

    /** @return array<string,string> */
    private static function msExact(): array
    {
        return [
            'Timetable' => 'Jadual waktu', 'Export PDF' => 'Eksport PDF', 'Add files' => 'Tambah fail',
            'More' => 'Lagi', 'Folders' => 'Folder', 'Add folder' => 'Tambah folder', 'Sort now' => 'Susun sekarang', 'to sort — tap to fix' => 'perlu disusun — ketik untuk baiki', 'to sort' => 'perlu disusun',
            'Dates' => 'Tarikh', 'Add classes' => 'Tambah kelas', 'Check & save' => 'Semak & simpan',
            'Your week' => 'Minggu anda', 'Select' => 'Pilih', 'Select all' => 'Pilih semua', 'Move' => 'Alih',
            'Delete' => 'Padam', 'Restore all' => 'Pulihkan semua', 'Empty' => 'Kosongkan',
            'Recycle Bin' => 'Tong Kitar Semula', 'Personal' => 'Peribadi', 'Unsorted' => 'Belum disusun',
            'Documents & notes' => 'Dokumen & nota', 'Upload photo' => 'Muat naik foto',
            'Add photos, files or video' => 'Tambah foto, fail atau video', 'Take a photo' => 'Ambil foto',
            'Import from Dropbox' => 'Import dari Dropbox', 'Connect Dropbox' => 'Sambung Dropbox',
            'Reconnect Dropbox' => 'Sambung semula Dropbox', 'Reconnect' => 'Sambung semula',
            'Disconnect Dropbox' => 'Putuskan Dropbox', 'Tips' => 'Petua', 'Account' => 'Akaun',
            'Sign out' => 'Log keluar', 'Privacy' => 'Privasi', 'Calendar' => 'Kalendar',
            'Attendance' => 'Kehadiran', 'Wallpaper' => 'Kertas dinding', 'Upload' => 'Muat naik',
            'Review photos' => 'Semak foto', 'Your account' => 'Akaun anda', 'Dropbox' => 'Dropbox',
            'Reconnect needed' => 'Perlu sambung semula', 'Settings' => 'Tetapan', 'Search' => 'Cari',
            'More tools' => 'Alat lain', 'Export' => 'Eksport', 'Back' => 'Kembali', 'Cancel' => 'Batal',
            'Save' => 'Simpan', 'Save timetable' => 'Simpan jadual waktu',
            'Add a missing class' => 'Tambah kelas yang hilang', 'Choose files' => 'Pilih fail',
            'Choose file' => 'Pilih fail', 'Choose .ics' => 'Pilih .ics', 'Import .ics' => 'Import .ics',
            'Import timetable' => 'Import jadual waktu', 'Paste timetable text' => 'Tampal teks jadual waktu',
            'Read pasted text' => 'Baca teks yang ditampal', 'Read with AI' => 'Baca dengan AI',
            'Add by hand' => 'Tambah secara manual', 'Add a class' => 'Tambah kelas',
            'Add another class' => 'Tambah kelas lain', 'Classes' => 'Kelas', 'Advanced options' => 'Pilihan lanjutan',
            'More formats: import an .ics calendar' => 'Format lain: import kalendar .ics',
            'Photo or PDF' => 'Foto atau PDF', 'Photos' => 'Foto', 'PDFs' => 'PDF', 'Slides' => 'Slaid',
            'Docs' => 'Dokumen', 'Data' => 'Data', 'ZIP' => 'ZIP', 'Images' => 'Imej',
            'Files & documents' => 'Fail & dokumen', 'Videos' => 'Video', 'All' => 'Semua',
            'All weeks' => 'Semua minggu', 'No week' => 'Tiada minggu', 'Week' => 'Minggu',
            'Next' => 'Seterusnya', 'Previous' => 'Sebelumnya', 'Open' => 'Buka', 'Rename' => 'Namakan semula',
            'Delete folder' => 'Padam folder', 'Undo' => 'Batal tindakan', 'Redo' => 'Buat semula',
            'Looks good' => 'Nampak betul', 'Edit photo' => 'Edit foto', 'Read text' => 'Baca teks',
            'Download' => 'Muat turun', 'Info' => 'Maklumat', 'Subject' => 'Subjek', 'Taken' => 'Diambil',
            'Why this folder?' => 'Mengapa folder ini?', 'Move to folder' => 'Alih ke folder',
            'Read from the photo' => 'Dibaca daripada foto', 'All photos' => 'Semua foto',
            'Review your photos' => 'Semak foto anda', 'Check your files' => 'Semak fail anda',
            'Photos added' => 'Foto ditambah', 'Check folders' => 'Semak folder',
            'Open sorting log' => 'Buka log susunan', 'By time' => 'Ikut masa', 'By Rakota' => 'Oleh Rakota',
            'Member since' => 'Ahli sejak', 'Back to my semesters' => 'Kembali ke semester saya',
            'Delete my account' => 'Padam akaun saya', 'Connect your Dropbox' => 'Sambung Dropbox anda',
            'Checking connection…' => 'Menyemak sambungan…', 'Add your class files' => 'Tambah fail kelas anda',
            'Photos, slides, PDFs and docs — sorted for you.' => 'Foto, slaid, PDF dan dokumen — disusun untuk anda.',
            'All photos are in.' => 'Semua foto sudah masuk.', 'Pick a folder' => 'Pilih folder',
            'All folders' => 'Semua folder', 'One PDF per course, grouped by week.' => 'Satu PDF bagi setiap kursus, dikelompokkan mengikut minggu.',
            'New folder' => 'Folder baharu', 'Folder' => 'Folder', 'Folder colour' => 'Warna folder',
            'No files selected' => 'Tiada fail dipilih', 'Upload files' => 'Muat naik fail',
            'Lecture packs' => 'Pek kuliah', 'Grouped by week' => 'Dikelompokkan mengikut minggu',
            'Photos, PDFs, slides and documents' => 'Foto, PDF, slaid dan dokumen',
            'Add your classes' => 'Tambah kelas anda', 'Dates' => 'Tarikh',
            'Check & save' => 'Semak & simpan', 'Your week' => 'Minggu anda',
            'Your semesters' => 'Semester anda', 'Switch semester or start a new one.' => 'Tukar semester atau mula yang baharu.',
            'New semester' => 'Semester baharu', 'Open a semester first' => 'Buka semester dahulu',
            'Pick one below, or create a new semester.' => 'Pilih satu di bawah, atau cipta semester baharu.',
            'Delete this semester' => 'Padam semester ini', 'Semester settings' => 'Tetapan semester',
            'Save details' => 'Simpan butiran', 'New folder' => 'Folder baharu',
            'Sorting log' => 'Log susunan', 'Calendar' => 'Kalendar', 'Attendance' => 'Kehadiran',
            'All files' => 'Semua fail', 'No files yet' => 'Belum ada fail'
        ];
    }

    /** @return array<string,string> */
    private static function msPhrases(): array
    {
        return [
            'Drop in class files — Rakota files them by your timetable. Anything unsure waits in Unsorted.' => 'Letakkan fail kelas — Rakota menyusunnya mengikut jadual waktu anda. Yang belum pasti menunggu di Belum disusun.',
            'First, add your timetable.' => 'Mula-mula, tambah jadual waktu anda.',
            'Then every photo you upload gets a subject folder automatically.' => 'Kemudian setiap foto yang dimuat naik akan masuk ke folder subjek secara automatik.',
            'Add your timetable once. Every photo you take during a class is filed into that subject automatically.' => 'Tambah jadual waktu sekali. Setiap foto yang diambil semasa kelas akan disimpan ke subjek itu secara automatik.',
            'Add your timetable once. Then uploads sort themselves into the right course folder.' => 'Tambah jadual waktu sekali. Kemudian muat naik akan disusun sendiri ke folder kursus yang betul.',
            'Add timetable' => 'Tambah jadual waktu', 'Import timetable photo or PDF' => 'Import foto atau PDF jadual waktu',
            'Drag a class to another day or time. Tap it to edit. Overlapping classes sit side by side.' => 'Seret kelas ke hari atau masa lain. Ketik untuk edit. Kelas yang bertindih akan diletakkan bersebelahan.',
            'Swipe sideways to see the rest of the week.' => 'Leret ke sisi untuk melihat seluruh minggu.',
            'Changes are kept only after you press Save.' => 'Perubahan hanya disimpan selepas anda tekan Simpan.',
            'Semester dates' => 'Tarikh semester', 'When the semester starts and ends. Used for week numbers in exports.' => 'Bila semester bermula dan tamat. Digunakan untuk nombor minggu dalam eksport.',
            'Add your classes' => 'Tambah kelas anda', 'Photo, screenshot, PDF, weekly grid, list or portal calendar. You can mix methods.' => 'Foto, tangkapan skrin, PDF, grid mingguan, senarai atau kalendar portal. Anda boleh campur kaedah.',
            'We read the file with the server AI reader. You check everything before saving.' => 'Kami membaca fail dengan pembaca AI pelayan. Anda semak semuanya sebelum simpan.',
            'One class per line, for example:' => 'Satu kelas setiap baris, contohnya:',
            'Just course, day and time. Room is optional.' => 'Hanya kursus, hari dan masa. Bilik adalah pilihan.',
            'Edit the full list. Most people only use the week above.' => 'Edit senarai penuh. Kebanyakan orang hanya guna minggu di atas.',
            'Grace period and one-off changes. Most people can skip this.' => 'Tempoh tangguh dan perubahan sekali sahaja. Kebanyakan orang boleh langkau ini.',
            'Save the timetable first, then download a 4K wallpaper made from these classes.' => 'Simpan jadual waktu dahulu, kemudian muat turun kertas dinding 4K daripada kelas ini.',
            'Adding a class timetable?' => 'Menambah jadual waktu kelas?',
            'Import it once and Rakota creates every class.' => 'Import sekali dan Rakota mencipta setiap kelas.',
            'Accepted: photos, PDF, PowerPoint, Word, Excel, text, ZIP and video.' => 'Diterima: foto, PDF, PowerPoint, Word, Excel, teks, ZIP dan video.',
            'Add photos, PDFs, slides or video' => 'Tambah foto, PDF, slaid atau video',
            'We place each file by class time. Drag anything wrong to the right folder.' => 'Kami letakkan setiap fail mengikut masa kelas. Seret yang salah ke folder betul.',
            'Reconnect Dropbox to finish syncing.' => 'Sambung semula Dropbox untuk menyelesaikan penyegerakan.',
            'Dropbox has not granted write access yet. Your files are safe in Rakota.' => 'Dropbox belum memberi akses tulis. Fail anda selamat dalam Rakota.',
            'file auto-sorted with low confidence. Check why, then confirm or move them.' => 'fail disusun automatik dengan keyakinan rendah. Semak sebabnya, kemudian sahkan atau alih.',
            'files auto-sorted with low confidence. Check why, then confirm or move them.' => 'fail disusun automatik dengan keyakinan rendah. Semak sebabnya, kemudian sahkan atau alih.',
            'They are in Unsorted.' => 'Ia berada di Belum disusun.', 'files need a folder.' => 'fail perlu folder.',
            'file needs a folder.' => 'fail perlu folder.', 'Semester details saved' => 'Butiran semester disimpan',
            'timetable and photos re-sorted' => 'jadual waktu dan foto disusun semula',
            'Want your week on your lock screen?' => 'Mahu minggu anda pada skrin kunci?',
            'Choose a timetable photo or PDF. You check the classes before saving.' => 'Pilih foto atau PDF jadual waktu. Anda semak kelas sebelum simpan.',
            'Import an .ics calendar' => 'Import kalendar .ics',
            'Weekly events become class slots. One-off events use their weekday.' => 'Acara mingguan menjadi slot kelas. Acara sekali sahaja menggunakan hari minggunya.',
            'Your semesters, files and Dropbox connection are linked to this account. Sign in on any device to reach the same data.' => 'Semester, fail dan sambungan Dropbox anda terikat pada akaun ini. Log masuk pada peranti lain untuk data yang sama.',
            'This removes every semester, file and connection.' => 'Ini memadam setiap semester, fail dan sambungan.',
            'Connect your own Dropbox to browse your photos and import them into Rakota. Your files stay in your account — Rakota can only see what you pick.' => 'Sambung Dropbox anda untuk melayari foto dan import ke Rakota. Fail kekal dalam akaun anda — Rakota hanya melihat apa yang anda pilih.',
            'Dropbox may show a "new app" warning — that\'s normal. Click Continue, then Allow.' => 'Dropbox mungkin tunjuk amaran "app baharu" — itu normal. Klik Teruskan, kemudian Benarkan.',
            'Reconnect once to grant write access. Rakota keeps every file and will finish the pending sync automatically.' => 'Sambung semula sekali untuk beri akses tulis. Rakota menyimpan setiap fail dan akan selesaikan penyegerakan yang tertunda secara automatik.',
            'Files reach our server for sorting. They are stored in a private folder and deleted after 30 days or when you press delete. Nobody on the team can browse them.' => 'Fail sampai ke pelayan kami untuk disusun. Ia disimpan dalam folder peribadi dan dipadam selepas 30 hari atau apabila anda tekan padam. Tiada ahli pasukan boleh melayarinya.',
            'Tip: if a friend sends slides on WhatsApp, share them as a document or save them from the gallery, so the time is not lost.' => 'Petua: jika rakan menghantar slaid di WhatsApp, kongsi sebagai dokumen atau simpan dari galeri supaya masa tidak hilang.',
            'Files here are hidden from your folders. Restore them any time, or empty the bin to delete them for good.' => 'Fail di sini disembunyikan daripada folder anda. Pulihkan bila-bila masa, atau kosongkan tong untuk padam selamanya.',
            'Recycle Bin is empty.' => 'Tong Kitar Semula kosong.', 'Deleted files will wait here until you empty the bin.' => 'Fail yang dipadam akan menunggu di sini sehingga anda kosongkan tong.',
            'No files here yet.' => 'Belum ada fail di sini.', 'Upload photos, PDFs or slides above.' => 'Muat naik foto, PDF atau slaid di atas.',
            'Drop in class files — Rakota files them by your timetable. Anything unsure waits in' => 'Letakkan fail kelas — Rakota menyusunnya mengikut jadual waktu anda. Yang belum pasti menunggu di',
            'Add your weekly classes once. Every photo you take during a class is filed into that subject automatically.' => 'Tambah kelas mingguan sekali. Setiap foto yang diambil semasa kelas akan disimpan ke subjek itu secara automatik.',
            'Folders' => 'Folder', 'files' => 'fail', 'file' => 'fail', 'shown' => 'dipaparkan',
            'subjects' => 'subjek', 'classes' => 'kelas', 'weeks' => 'minggu', 'days' => 'hari',
            'No files selected' => 'Tiada fail dipilih', 'Choose files' => 'Pilih fail',
            'Upload files' => 'Muat naik fail', 'New folder' => 'Folder baharu',
            'Add folder' => 'Tambah folder', 'Folder colour' => 'Warna folder',
            'Drop in class files — Rakota files them by your timetable. Anything unsure waits in ' => 'Letakkan fail kelas — Rakota menyusunnya mengikut jadual waktu anda. Yang belum pasti menunggu di ',
            'Files here are hidden from your folders. Restore them any time, or empty the bin to delete them for good.' => 'Fail di sini disembunyikan daripada folder anda. Pulihkan bila-bila masa, atau kosongkan tong untuk padam selamanya.'
        ];
    }

}
