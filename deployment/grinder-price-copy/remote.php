<?php
declare(strict_types=1);

function swap_copy(string $file, string $contents, int $mode): void {
    $tmp = dirname($file).'/.copy-'.bin2hex(random_bytes(12));
    $f = fopen($tmp, 'xb');
    if ($f === false) throw new RuntimeException('Cannot stage catalogue');
    try {
        try {
            if (fwrite($f, $contents) !== strlen($contents) || !fflush($f)) throw new RuntimeException('Cannot write catalogue');
        } finally { fclose($f); }
        if (!chmod($tmp, $mode) || !rename($tmp, $file)) throw new RuntimeException('Cannot replace catalogue');
    } finally { if (is_file($tmp)) unlink($tmp); }
}

try {
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only');
    umask(0077);
    $mode = '__MODE__';
    $token = '__TOKEN__';
    $expected = '__EXPECTED__';
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new RuntimeException('Invalid release identifier');
    $file = 'public_html/data.json';
    $dir = 'rentmor-control-private';
    if (is_link($file) || !is_file($file) || is_link($dir) || !is_dir($dir) || (fileperms($dir)&0077)) {
        throw new RuntimeException('Unexpected catalogue or backup path');
    }
    if (is_link($file.'.lock')) throw new RuntimeException('Invalid lock');
    $lock = fopen($file.'.lock', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Catalogue locked');
    try {
        $raw = file_get_contents($file, false, null, 0, 2000001);
        if (!is_string($raw) || strlen($raw)>2000000) throw new RuntimeException('Invalid catalogue size');
        $sha = hash('sha256', $raw);
        $perms = fileperms($file)&0777;
        $backup = $dir.'/grinder-copy-'.$token.'.before';
        if ($mode === 'rollback') {
            if ($sha !== $expected || is_link($backup) || !is_file($backup) || (fileperms($backup)&0077)) {
                throw new RuntimeException('Concurrent catalogue change blocks rollback');
            }
            $old = file_get_contents($backup);
            if (!is_string($old) || change_grinder_copy($old) !== $raw) throw new RuntimeException('Backup verification refused');
            swap_copy($file, $old, $perms);
            if (file_get_contents($file) !== $old) throw new RuntimeException('Rollback verification failed');
            echo "COPY_ROLLBACK_OK\n";
        } else {
            $new = change_grinder_copy($raw);
            $next = hash('sha256', $new);
            if ($mode === 'preview') {
                echo "COPY_PREVIEW $sha $next\n";
            } elseif ($mode === 'apply' && $sha === $expected) {
                if ($new !== $raw) {
                    $f = fopen($backup, 'xb');
                    if (!$f) throw new RuntimeException('Cannot create private backup');
                    try {
                        if (fwrite($f, $raw) !== strlen($raw) || !fflush($f)) throw new RuntimeException('Cannot write backup');
                    } finally { fclose($f); }
                    if ((fileperms($backup)&0077) || file_get_contents($backup) !== $raw) throw new RuntimeException('Backup verification failed');
                    swap_copy($file, $new, $perms);
                    if (file_get_contents($file) !== $new) {
                        swap_copy($file, $raw, $perms);
                        throw new RuntimeException('Catalogue readback failed; restored verified backup');
                    }
                }
                echo "COPY_APPLY_OK $next\n";
            } else { throw new RuntimeException('Catalogue changed since preview'); }
        }
    } finally { flock($lock, LOCK_UN); fclose($lock); }
} catch (RuntimeException $e) {
    fwrite(STDOUT, "COPY_REFUSED ".$e->getMessage()."\n");
    exit(1);
} catch (Throwable $e) { fwrite(STDOUT, "COPY_FAILED ".get_class($e)."\n"); exit(1); }
