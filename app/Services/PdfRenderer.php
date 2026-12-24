<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Turns an HTML page into a PDF with the headless Chrome / Edge already on the
 * machine (same engine for payslips and reports).
 */
class PdfRenderer
{
    public function render(string $html, string $key, int $timeoutSeconds = 60): string
    {
        $directory = storage_path('app/pdf-work');
        File::ensureDirectoryExists($directory);
        // A profile of its own for every PDF (removed after): the web server and the command line are different
        // users, and a shared profile left files one of them could not open, so Chrome quit without a PDF.
        $profileDirectory = $directory . DIRECTORY_SEPARATOR . 'profile-' . uniqid('', true);
        File::ensureDirectoryExists($profileDirectory);
        // A home of its own for each user, which it can write: Chrome keeps its cache, fonts list and settings there
        // (the web server's own home, e.g. /var/www, cannot be written).
        $homes = storage_path('app/chrome-home');
        if (! File::isDirectory($homes)) {
            // Group-writable, so the other user (web server / command line) can add its own home here too.
            File::makeDirectory($homes, 0775, true, true);
            @chmod($homes, 0775);
        }
        $home = $homes . DIRECTORY_SEPARATOR . (function_exists('posix_geteuid') ? posix_geteuid() : 'user');
        foreach (['', '/.config', '/.cache', '/.local/share'] as $sub) {
            File::ensureDirectoryExists($home . $sub);
        }

        $safeKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', $key);
        $htmlPath = $directory . DIRECTORY_SEPARATOR . $safeKey . '-' . uniqid() . '.html';
        $pdfPath = $directory . DIRECTORY_SEPARATOR . $safeKey . '-' . uniqid() . '.pdf';

        File::put($htmlPath, $html);

        $chrome = $this->chromeExecutable();
        if (! $chrome) {
            File::delete($htmlPath);
            abort(500, __('messages.pdf.engine_missing'));
        }

        $process = new Process([
            $chrome,
            '--headless',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            '--no-first-run',
            '--allow-file-access-from-files',
            '--user-data-dir=' . $profileDirectory,
            '--print-to-pdf=' . $pdfPath,
            '--no-pdf-header-footer',
            'file:///' . str_replace('\\', '/', $htmlPath),
        ], null, [
            'HOME' => $home,
            'XDG_CONFIG_HOME' => $home . '/.config',
            'XDG_CACHE_HOME' => $home . '/.cache',
            'XDG_DATA_HOME' => $home . '/.local/share',
            // No desktop message bus on a server: without this Chrome fills the log with dbus errors.
            'DBUS_SESSION_BUS_ADDRESS' => 'disabled:',
        ]);
        $process->setTimeout($timeoutSeconds);
        $process->run();

        File::delete($htmlPath);
        File::deleteDirectory($profileDirectory);

        if (! $process->isSuccessful() || ! File::exists($pdfPath)) {
            Log::error('PDF generation failed.', [
                'key' => $key,
                'exit_code' => $process->getExitCode(),
                'error' => $this->usefulOutput($process->getErrorOutput()),
            ]);
            abort(500, __('messages.pdf.failed'));
        }

        return $pdfPath;
    }

    /** Chrome's output without the harmless server noise (fonts cache, dbus, dconf), at most 4000 characters. */
    private function usefulOutput(string $output): string
    {
        $lines = array_filter(preg_split('/\R/', $output), function ($line) {
            $line = trim($line);

            return $line !== '' && ! preg_match('#Fontconfig|/fontconfig$|dbus/|dconf|DBus#', $line);
        });

        return mb_substr(implode("\n", $lines), 0, 4000);
    }

    /** Logo as a data URL so the offline HTML file can show it. */
    public function logoDataUrl(?string $logoPath): ?string
    {
        if (! $logoPath) {
            return null;
        }

        $path = public_path($logoPath);
        if (! File::exists($path)) {
            return null;
        }

        return 'data:' . (File::mimeType($path) ?: 'image/png') . ';base64,' . base64_encode(File::get($path));
    }

    private function chromeExecutable(): ?string
    {
        foreach ([
            env('PDF_BROWSER_PATH'),
            'C:\Program Files\Google\Chrome\Application\chrome.exe',
            'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
            'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
            'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
            '/usr/bin/google-chrome',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
        ] as $path) {
            if ($path && File::exists($path)) {
                return $path;
            }
        }

        return null;
    }
}
