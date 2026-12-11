<?php
/**
 * Writes the export ZIP.
 *
 * Documents are added from files on disk (not strings) so a large export does not
 * hold every PDF in memory until ZipArchive::close(). Checksums of every entry are
 * collected for an optional SHA256SUMS file (verify with `sha256sum -c SHA256SUMS`).
 *
 * No Blesta dependencies; PHP 7.2 compatible. Requires ext-zip.
 */
class InvoiceExportArchiveBuilder
{
    /** @var ZipArchive */
    private $zip;
    /** @var string Absolute path of the ZIP being written */
    private $zip_path;
    /** @var string Folder every entry is placed in, e.g. "invoices-2026-11/" */
    private $root;
    /** @var array Relative path => sha256 */
    private $checksums = [];
    /** @var int */
    private $entries = 0;

    /**
     * @param string $zip_path Absolute path to create (overwritten if it exists)
     * @param string $root_folder Top-level folder inside the ZIP ('' for none)
     * @throws RuntimeException When ext-zip is missing or the file cannot be created
     */
    public function __construct($zip_path, $root_folder = '')
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP zip extension (ZipArchive) is not installed.');
        }

        $this->zip = new ZipArchive();
        $result = $this->zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($result !== true) {
            throw new RuntimeException('Unable to create ZIP file (ZipArchive error ' . (int) $result . ').');
        }

        $this->zip_path = $zip_path;
        $root_folder = trim((string) $root_folder, '/');
        $this->root = $root_folder === '' ? '' : $root_folder . '/';
    }

    /**
     * Add a file from disk. The file must exist until finish() is called.
     *
     * @param string $relative_path Path inside the root folder
     * @param string $file Absolute path on disk
     * @param bool $compress PDFs are already compressed; storing them is faster
     */
    public function addFile($relative_path, $file, $compress = false)
    {
        $name = $this->root . ltrim($relative_path, '/');
        if (!$this->zip->addFile($file, $name)) {
            throw new RuntimeException('Unable to add "' . $relative_path . '" to the ZIP file.');
        }
        $this->setCompression($name, $compress);
        $this->checksums[$relative_path] = hash_file('sha256', $file);
        $this->entries++;
    }

    /**
     * Add an in-memory document (CSV, README, ...).
     *
     * @param string $relative_path Path inside the root folder
     * @param string $contents
     */
    public function addString($relative_path, $contents)
    {
        $name = $this->root . ltrim($relative_path, '/');
        if (!$this->zip->addFromString($name, (string) $contents)) {
            throw new RuntimeException('Unable to add "' . $relative_path . '" to the ZIP file.');
        }
        $this->checksums[$relative_path] = hash('sha256', (string) $contents);
        $this->entries++;
    }

    /**
     * Write SHA256SUMS (optional) and close the archive.
     *
     * @param bool $with_checksums
     * @return array ['path' => string, 'size' => int, 'sha256' => string, 'entries' => int]
     */
    public function finish($with_checksums = true)
    {
        if ($with_checksums && $this->checksums) {
            ksort($this->checksums, SORT_STRING);
            $lines = '';
            foreach ($this->checksums as $path => $hash) {
                $lines .= $hash . '  ' . $path . "\n";
            }
            $this->zip->addFromString($this->root . 'SHA256SUMS', $lines);
            $this->entries++;
        }

        if (!$this->zip->close()) {
            throw new RuntimeException('Unable to write the ZIP file.');
        }
        clearstatcache(true, $this->zip_path);

        return [
            'path' => $this->zip_path,
            'size' => (int) filesize($this->zip_path),
            'sha256' => hash_file('sha256', $this->zip_path),
            'entries' => $this->entries,
        ];
    }

    /**
     * Abort and remove the partial file.
     */
    public function discard()
    {
        // close() can fail on an empty or broken archive; the file is removed either way
        try {
            @$this->zip->close();
        } catch (Throwable $e) {
            // Ignore: we're discarding the file
        }
        if (is_file($this->zip_path)) {
            @unlink($this->zip_path);
        }
    }

    private function setCompression($name, $compress)
    {
        if (method_exists($this->zip, 'setCompressionName')) {
            $this->zip->setCompressionName($name, $compress ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE);
        }
    }
}
