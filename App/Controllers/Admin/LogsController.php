<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\CMS\Auth;
use Core\Folder\Path;

/**
 * Read-only viewer for Core\Log's plain-text files under Logs/ - PHP errors
 * routed through Core\Exception\Handler::errorHandler() land here (formatted
 * as "Fatal Error/Warning/Notice/Deprecated (code): message on line N, in
 * file X") alongside general app log lines Core\Log::write() is called with
 * directly elsewhere - both share the same "[timestamp] (script) message"
 * format, parsed by parseLine() below.
 *
 * Gated on settings.manage (not a dedicated permission) - same sensitivity
 * tier as Settings/DB config, and log lines routinely contain server file
 * paths, request URIs, and stack-trace-adjacent detail.
 *
 * GET  /admin/logs       -> index()
 * POST /admin/logs/clear -> clear()
 */
class LogsController extends BaseController
{
    protected string $module = '';

    /** Newest N lines considered per page - files are read tail-first, oldest entries are just never paged to. */
    private const PER_PAGE = 100;

    /** Hard cap on how many trailing lines are ever parsed from one file, regardless of page - a safety bound against a pathologically huge log. */
    private const MAX_LINES_SCANNED = 5000;

    private const LINE_PATTERN = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s*\(([^)]*)\)\s*(.*)$/s';

    private const SEVERITY_PATTERNS = [
        'error'      => '/^(Fatal Error|Unknown Error)\b/',
        'warning'    => '/^Warning\b/',
        'notice'     => '/^(Notice|Deprecated)\b/',
    ];

    public function index(): void
    {
        $this->requirePermission('settings.manage');

        $files = $this->listLogFiles();

        $selected = $this->resolveSelectedFile($this->input->get('file') ?? '', $files);
        $search   = trim($this->input->get('q') ?? '');
        $page     = max(1, (int) ($this->input->get('page') ?? 1));

        $entries    = [];
        $totalLines = 0;
        if ($selected !== null) {
            [$entries, $totalLines] = $this->readEntries($selected['path'], $search, $page);
        }

        $this->adminRender('admin/logs/index', [
            'files'       => $files,
            'selected'    => $selected,
            'search'      => $search,
            'page'        => $page,
            'totalPages'  => (int) max(1, ceil($totalLines / self::PER_PAGE)),
            'entries'     => $entries,
        ], 'Error Logs', 'error-logs');
    }

    /** @return array<int, array{name: string, path: string, size: int, modified: int}> */
    private function listLogFiles(): array
    {
        // Core\Log::setLogName() allows one folder level, e.g. mailer/mailer
        $paths = array_merge(
            glob(Path::LOGS . '*.log') ?: [],
            glob(Path::LOGS . '*' . DS . '*.log') ?: []
        );

        $files = array_map(static fn(string $path): array => [
            'name'     => str_replace(DS, '/', substr($path, strlen(Path::LOGS))),
            'path'     => $path,
            'size'     => filesize($path) ?: 0,
            'modified' => filemtime($path) ?: 0,
        ], array_filter($paths, 'is_file'));

        usort($files, static fn($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    /**
     * Only ever resolves to a file this same listLogFiles() scan already found
     * inside Path::LOGS - the requested name is matched against that list by name,
     * never turned into a path itself, so `../`-style traversal has nothing
     * to reach even before considering it.
     */
    private function resolveSelectedFile(string $requestedName, array $files): ?array
    {
        if ($files === []) {
            return null;
        }

        foreach ($files as $file) {
            if ($file['name'] === $requestedName) {
                return $file;
            }
        }

        return $files[0];
    }

    /**
     * Reads up to MAX_LINES_SCANNED trailing lines, newest-first, optionally
     * filtered by a case-insensitive substring match against the raw line
     * before parsing, then returns the one page's worth of parsed entries.
     *
     * @return array{0: array<int, array{timestamp: string, script: string, message: string, severity: string}>, 1: int}
     */
    private function readEntries(string $path, string $search, int $page): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [[], 0];
        }

        $lines = explode("\n", rtrim($raw, "\n"));
        $lines = array_slice($lines, -self::MAX_LINES_SCANNED);
        $lines = array_reverse($lines); // newest last-written line first

        if ($search !== '') {
            $lines = array_values(array_filter($lines, static fn($l) => stripos($l, $search) !== false));
        }

        $total = count($lines);
        $offset = (max(1, $page) - 1) * self::PER_PAGE;
        $pageLines = array_slice($lines, $offset, self::PER_PAGE);

        return [array_map($this->parseLine(...), $pageLines), $total];
    }

    /** @return array{timestamp: string, script: string, message: string, severity: string} */
    private function parseLine(string $line): array
    {
        if (preg_match(self::LINE_PATTERN, $line, $m) !== 1) {
            return ['timestamp' => '', 'script' => '', 'message' => $line, 'severity' => 'info'];
        }

        $message = $m[3];
        $severity = 'info';
        foreach (self::SEVERITY_PATTERNS as $level => $pattern) {
            if (preg_match($pattern, $message) === 1) {
                $severity = $level;
                break;
            }
        }

        return ['timestamp' => $m[1], 'script' => $m[2], 'message' => $message, 'severity' => $severity];
    }

    /** POST /admin/logs/clear */
    public function clear(): void
    {
        $this->requirePermission('settings.manage');

        $token = $this->input->post('csrf_token') ?? '';
        if (!$this->csrf->validateToken($token)) {
            $this->flash('error', 'Security token invalid.');
            $this->redirect($this->baseUrl . '/admin/logs');
        }

        // Match the submitted name against the scan, never build a path from it
        $file    = trim($this->input->post('file', false) ?? '');
        $cleared = 0;
        foreach ($this->listLogFiles() as $f) {
            if ($file === '' || $f['name'] === $file) {
                $cleared += @file_put_contents($f['path'], '') !== false ? 1 : 0;
            }
        }

        Auth::audit('logs.clear', 'logs', '', ['file' => $file ?: 'all']);
        $this->flash('success', "Cleared {$cleared} log file(s).");
        $this->redirect($this->baseUrl . '/admin/logs');
    }
}
