<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Menangkap kelas yang dipakai tanpa import di app/, routes/, database/.
 *
 * Nama kelas yang tidak bisa di-resolve baru melempar Error "Class ... not found" saat baris
 * itu dijalankan (bukan saat file dimuat), jadi php -l lolos dan bug muncul sebagai HTTP 500
 * di production. Kasus nyata: ubah role employee (RoleId), export timesheet (ExportColumns).
 *
 * Yang diperiksa: `Nama::x`, `new Nama`, `instanceof Nama`, `catch (Nama $e)` dengan nama tanpa
 * namespace yang tidak di-import, tidak dideklarasikan di file itu, dan tidak ada di namespace-nya.
 * Nama kelas global PHP (Exception, DateTime, ...) tanpa `use`/backslash juga ditandai.
 */
class UnresolvedClassReferenceTest extends TestCase
{
    /**
     * Temuan yang sudah diketahui dan belum diperbaiki. Format: "path|Nama".
     * Kosong sekarang; jangan menambah baris tanpa alasan, perbaiki importnya.
     */
    private const KNOWN = [];

    public function test_no_unresolved_class_references(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        // Indeks semua tipe yang dideklarasikan, tanpa autoload: class_exists() meng-autoload
        // ratusan kelas dan terbukti mengubah state test lain di suite penuh (LaporTest gagal).
        $files = [];
        $index = [];
        foreach (['app', 'routes', 'database'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php' || str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $files[$rel] = file_get_contents($file->getPathname());
                foreach (self::declaredTypes($files[$rel]) as $fq) {
                    $index[strtolower($fq)] = true;
                }
            }
        }

        foreach ($files as $rel => $code) {
            foreach (self::scan($code, $index) as [$line, $name, $why]) {
                if (!in_array("$rel|$name", self::KNOWN, true)) {
                    $found[] = "$rel:$line  $name  ($why)";
                }
            }
        }

        $this->assertSame([], $found, "Kelas dipakai tanpa import / tidak ditemukan:\n" . implode("\n", $found));
    }

    /** @return list<string> nama lengkap kelas/interface/trait/enum yang dideklarasikan di kode ini */
    private static function declaredTypes(string $code): array
    {
        $tokens = token_get_all($code);
        $n = count($tokens);
        $ns = '';
        $types = [];
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t)) {
                continue;
            }
            if ($t[0] === T_NAMESPACE) {
                $name = '';
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED], true)) {
                        $name .= $tokens[$j][1];
                    } elseif ($tokens[$j] === ';' || $tokens[$j] === '{') {
                        break;
                    }
                }
                $ns = $name;
            } elseif (in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                $p = $i - 1;
                while ($p >= 0 && is_array($tokens[$p]) && in_array($tokens[$p][0], [T_WHITESPACE, T_COMMENT], true)) {
                    $p--;
                }
                if (is_array($tokens[$p] ?? null) && $tokens[$p][0] === T_DOUBLE_COLON) {
                    continue; // Foo::class
                }
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $types[] = ($ns !== '' ? $ns . '\\' : '') . $tokens[$j][1];
                    }
                    break;
                }
            }
        }

        return $types;
    }

    /** @return list<array{int,string,string}> [line, name, reason] */
    private static function scan(string $code, array $index): array
    {
        $skip = ['self', 'static', 'parent', 'true', 'false', 'null'];
        $tokens = token_get_all($code);
        $n = count($tokens);
        $ns = '';
        $imports = [];
        $declared = [];
        $out = [];

        $isSpace = fn ($t) => is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        $prevSig = function (int $i) use ($tokens, $isSpace) {
            for ($p = $i - 1; $p >= 0; $p--) {
                if (!$isSpace($tokens[$p])) {
                    return [$tokens[$p], $p];
                }
            }
            return [null, -1];
        };
        $nextSig = function (int $i) use ($tokens, $n, $isSpace) {
            for ($q = $i + 1; $q < $n; $q++) {
                if (!$isSpace($tokens[$q])) {
                    return $tokens[$q];
                }
            }
            return null;
        };

        // Pass 1: namespace dan tipe yang dideklarasikan.
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t)) {
                continue;
            }
            if ($t[0] === T_NAMESPACE) {
                $name = '';
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED], true)) {
                        $name .= $tokens[$j][1];
                    } elseif ($tokens[$j] === ';' || $tokens[$j] === '{') {
                        break;
                    }
                }
                $ns = $name;
            }
            if (in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                [$prev] = $prevSig($i);
                if (is_array($prev) && $prev[0] === T_DOUBLE_COLON) {
                    continue; // Foo::class
                }
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $declared[strtolower($tokens[$j][1])] = true;
                    }
                    break;
                }
            }
        }

        // Pass 2: import `use` tingkat atas (kedalaman kurung 0), termasuk grup dan alias.
        $depth = 0;
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($t === '}') {
                $depth--;
            }
            if (is_array($t) && $t[0] === T_USE && $depth === 0) {
                $stmt = '';
                for ($j = $i + 1; $j < $n && $tokens[$j] !== ';'; $j++) {
                    $stmt .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                }
                $stmt = preg_replace('/^(function|const) /', '', preg_replace('/\s+/', ' ', trim($stmt)));
                $parts = preg_match('/^(.*)\{(.*)\}$/', $stmt, $m) ? explode(',', $m[2]) : explode(',', $stmt);
                foreach ($parts as $part) {
                    $part = trim($part);
                    $short = preg_match('/ as (\w+)$/i', $part, $a) ? $a[1] : substr(strrchr('\\' . $part, '\\'), 1);
                    $imports[strtolower($short)] = true;
                }
            }
        }

        // Pass 3: pemakaian nama tanpa namespace.
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t) || $t[0] !== T_STRING) {
                continue;
            }
            $name = $t[1];
            $lname = strtolower($name);
            if (in_array($lname, $skip, true) || isset($imports[$lname]) || isset($declared[$lname])) {
                continue;
            }

            [$prev, $p] = $prevSig($i);
            $next = $nextSig($i);

            if (is_array($prev) && in_array($prev[0], [T_NS_SEPARATOR, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_FUNCTION, T_CONST, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_NAMESPACE, T_GOTO], true)) {
                continue;
            }

            $isStatic = is_array($next) && $next[0] === T_DOUBLE_COLON;
            $isNew = is_array($prev) && in_array($prev[0], [T_NEW, T_INSTANCEOF], true);
            $isCatch = false;
            if ($prev === '(') {
                [$pp] = $prevSig($p);
                $isCatch = is_array($pp) && $pp[0] === T_CATCH;
            }
            if (!$isStatic && !$isNew && !$isCatch) {
                continue;
            }

            $fq = ($ns !== '' ? $ns . '\\' : '') . $name;
            if (isset($index[strtolower($fq)])) {
                continue;
            }
            // Kelas bawaan PHP sudah termuat; $autoload=false mencegah memuat kelas aplikasi.
            $isInternal = class_exists($name, false) || interface_exists($name, false) || enum_exists($name, false);
            if ($ns !== '' && $isInternal) {
                $out[] = [$t[2], $name, "kelas global PHP tanpa \\ atau use, jadi di-resolve ke $fq"];
            } elseif ($ns === '' && ($isInternal || isset($index[strtolower($name)]))) {
                continue;
            } else {
                $out[] = [$t[2], $name, "tidak ditemukan: $fq"];
            }
        }

        return $out;
    }
}
