<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** In-process single-use private spool. Never persist or serialize it. The caller must use immediately, not cache as authorization. */
final class PreparedPrivateDownload implements JsonSerializable
{
    /** @param resource $stream */
    public function __construct(
        private $stream,
        public readonly int $bytes,
        public readonly string $mediaType,
        public readonly string $filename,
    ) {}

    /** @param resource $destination */
    public function copyTo($destination): int|false
    {
        if (! is_resource($this->stream)) {
            return false;
        }
        try {
            return stream_copy_to_stream($this->stream, $destination, $this->bytes);
        } finally {
            $this->close();
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function __clone() {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Private download resources cannot be serialized.');
    }
}
