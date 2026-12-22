<?php

namespace Laracord\Foundation;

class Archive
{
    /**
     * The version of the PHAR format.
     */
    protected const VERSION = 0x1110;

    /**
     * The flag of a compressed archive or file.
     */
    protected const COMPRESSED = 0x1000;

    /**
     * The flag of a signed archive.
     */
    protected const SIGNED = 0x10000;

    /**
     * The flag of a SHA-256 signature.
     */
    protected const SHA256 = 0x0003;

    /**
     * The entries of the files in the archive.
     */
    protected array $entries = [];

    /**
     * The compressed contents of the files in the archive.
     */
    protected array $contents = [];

    /**
     * Add a file to the archive.
     */
    public function add(string $path, string $contents): self
    {
        $path = str_replace('\\', '/', $path);
        $compressed = gzdeflate($contents);

        $this->contents[$path] = $compressed;

        $this->entries[$path] = pack('V', strlen($path)).$path.pack(
            'V6',
            strlen($contents),
            time(),
            strlen($compressed),
            crc32($contents),
            static::COMPRESSED | 0644,
            0,
        );

        return $this;
    }

    /**
     * Get the contents of the archive.
     */
    public function build(string $stub): string
    {
        $manifest = pack('VnV3', count($this->entries), static::VERSION, static::SIGNED | static::COMPRESSED, 0, 0);
        $manifest .= implode('', $this->entries);

        $archive = rtrim($stub)." ?>\r\n".pack('V', strlen($manifest)).$manifest.implode('', $this->contents);

        return $archive.hash('sha256', $archive, true).pack('V', static::SHA256).'GBMB';
    }
}
