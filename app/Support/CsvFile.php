<?php

namespace App\Support;

/**
 * A CSV file written a chunk at a time (for exports made in the background): rows go straight to disk
 * and are flushed every CHUNK rows, so a big export never holds the whole file in memory.
 */
class CsvFile
{
    public const CHUNK = 500;

    /** @var resource */
    private $handle;
    private string $path;
    private int $rows = 0;

    public function __construct(string $name)
    {
        $directory = storage_path('app/pdf-work');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $this->path = $directory . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) . '-' . uniqid() . '.csv';
        $this->handle = fopen($this->path, 'w');
        fwrite($this->handle, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
    }

    public function add(array $row): void
    {
        fputcsv($this->handle, CsvCell::row($row));
        if (++$this->rows % self::CHUNK === 0) {
            fflush($this->handle);
        }
    }

    public function rows(): int
    {
        return $this->rows;
    }

    /** Closes the file; returns its path. */
    public function close(): string
    {
        fclose($this->handle);

        return $this->path;
    }
}
