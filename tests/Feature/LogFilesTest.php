<?php

namespace Tests\Feature;

use App\Logging\SplitDailyLogger;
use App\Support\AccentColors;
use App\Support\LogRetention;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Logs by date in error / info folders, removed after LOG_RETENTION_DAYS; plain colours for old browsers. */
class LogFilesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/payroll-logs-' . uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_errors_and_the_rest_go_to_their_own_dated_files(): void
    {
        $logger = (new SplitDailyLogger())(['path' => $this->folder, 'level' => 'debug']);
        $logger->info('an info line');
        $logger->warning('a warning line');
        $logger->error('an error line');
        $logger->critical('a critical line');
        $logger->close();

        $date = date('Y-m-d');
        $errors = file_get_contents($this->folder . "/error/error-$date.log");
        $info = file_get_contents($this->folder . "/info/info-$date.log");
        $this->assertStringContainsString('an error line', $errors);
        $this->assertStringContainsString('a critical line', $errors);
        $this->assertStringNotContainsString('an info line', $errors);
        $this->assertStringContainsString('an info line', $info);
        $this->assertStringContainsString('a warning line', $info);
        $this->assertStringNotContainsString('an error line', $info);
    }

    public function test_the_app_log_uses_them(): void
    {
        $this->assertContains('split', config('logging.channels.stack.channels'));
    }

    public function test_only_files_older_than_the_days_in_env_are_removed(): void
    {
        Carbon::setTestNow(Carbon::create(2030, 3, 21, 10));
        config(['logging.retention_days' => 20]);
        // A folder of its own: the real storage/logs must never be touched (its files are all "old" in 2030).
        $dir = $this->folder . '/info';
        File::ensureDirectoryExists($dir);
        $old = "$dir/info-2030-02-28.log";
        $edge = "$dir/info-2030-03-01.log";
        $other = "$dir/keep-2030-01-01.log";
        foreach ([$old, $edge, $other] as $file) {
            file_put_contents($file, 'x');
        }

        config(['logging.retention_days' => 0]);
        $this->assertSame(0, LogRetention::prune($this->folder), '0 keeps all');
        $this->assertFileExists($old);

        config(['logging.retention_days' => 20]);
        LogRetention::prune($this->folder);
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($edge, 'Exactly 20 days old stays');
        $this->assertFileExists($other, 'Only this app\'s own dated logs');

        @unlink($edge);
        @unlink($other);
        Carbon::setTestNow();
    }

    public function test_accent_tints_are_plain_colours_for_old_browsers(): void
    {
        $css = AccentColors::css('#d93d2f');
        $this->assertStringContainsString('--payroll-accent: #d93d2f;', $css);
        $this->assertStringContainsString('--payroll-accent-a14: rgba(217, 61, 47, 0.14);', $css);
        $this->assertSame('#000000', AccentColors::mix('#ffffff', 0, '#000000'));
        $this->assertSame('#808080', AccentColors::mix('#ffffff', 50, '#000000'));

        $sheet = file_get_contents(public_path('css/payroll.css'));
        $this->assertStringNotContainsString('color-mix', $sheet);
        preg_match_all('/--payroll-accent-([adw]\d+)\)/', $sheet, $used);
        foreach (array_unique($used[1]) as $name) {
            $this->assertStringContainsString("--payroll-accent-$name:", $css, "$name is used by payroll.css");
        }
    }
}
