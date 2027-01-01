<?php
/**
 * Shared utility helpers for admin pages.
 */
function adminGetInitials(string $name, string $fallback = 'U'): string {
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $out .= strtoupper(mb_substr($p, 0, 1));
        }
        if (mb_strlen($out) === 2) {
            break;
        }
    }
    return $out !== '' ? $out : $fallback;
}

// CHANGED: Shared weekly admin log helpers for user and driver-verification history.
function sanitize_log_field(string $val): string {
    return str_replace(["\t", "\r", "\n"], ' ', trim($val));
}

function current_log_week(): string {
    $ts = (date('l') === 'Wednesday') ? strtotime('today') : strtotime('last Wednesday');
    return date('Y-m-d', $ts);
}

function sync_weekly_log_file(string $logPath): void {
    $weekKey = current_log_week();
    $headerLine = "#WEEK:" . $weekKey . "\n";
    if (!is_file($logPath)) {
        file_put_contents($logPath, $headerLine, LOCK_EX);
        return;
    }
    $handle = fopen($logPath, 'c+');
    if ($handle === false) return;
    if (flock($handle, LOCK_EX)) {
        $firstLine = fgets($handle);
        if (trim((string)$firstLine) !== '#WEEK:' . $weekKey) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $headerLine);
        }
        fflush($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);
}

function append_admin_log(string $action, string $targetID, string $targetName, string $source, string $details): void {
    $logPath = __DIR__ . '/admin_action_log.txt';
    sync_weekly_log_file($logPath);
    $line = implode("\t", [
        date('Y-m-d H:i:s'),
        sanitize_log_field($action),
        sanitize_log_field($targetID),
        sanitize_log_field($targetName),
        sanitize_log_field($source),
        sanitize_log_field($details),
    ]) . "\n";
    file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
}

function read_admin_logs(): array {
    $logPath = __DIR__ . '/admin_action_log.txt';
    sync_weekly_log_file($logPath);
    if (!is_file($logPath)) return [];
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines) || empty($lines)) return [];
    $rows = [];
    foreach (array_reverse($lines) as $line) {
        if (strpos($line, '#WEEK:') === 0) continue;
        $parts = explode("\t", $line);
        if (count($parts) < 6) continue;
        $rows[] = [
            'timestamp' => $parts[0],
            'action' => $parts[1],
            'targetID' => $parts[2],
            'targetName' => $parts[3],
            'source' => $parts[4],
            'details' => $parts[5],
        ];
    }
    return $rows;
}

