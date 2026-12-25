<?php

namespace App\Services\Backups;

use Generator;
use RuntimeException;

/**
 * The backup file format: a stream of records (SQL statements and files),
 * compressed with gzip, then encrypted with libsodium's secretstream
 * (XChaCha20-Poly1305) in 64 KB chunks. Every chunk is authenticated, and
 * the last one is marked final, so a changed, reordered or cut-short file is
 * refused when read. Pure PHP: no mysqldump, tar or shell access needed,
 * which shared hosting often doesn't allow.
 *
 * File: "LUMORABK1" + secretstream header (24 bytes) + chunks, each a 4-byte
 * length and the ciphertext. Inside, each record is a type byte, a 4-byte
 * length and the payload.
 */
final class BackupStream
{
    public const MAGIC = 'LUMORABK1';

    public const HEADER = 'H';     // JSON: format, created_at, app

    public const STATEMENT = 'S';  // one SQL statement

    public const FILE_START = 'F'; // JSON: disk, path, size

    public const FILE_DATA = 'D';  // part of the file

    public const FILE_END = 'E';

    public const MANIFEST = 'M';   // JSON: counts and a checksum of everything before it

    private const CHUNK = 65536;

    /**
     * The 32-byte key from BACKUP_KEY ("base64:…" or plain base64).
     */
    public static function key(): string
    {
        $configured = (string) config('lumora.backups.key');
        $key = base64_decode(str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY is missing or not a 32-byte base64 key. See docs/11-go-live-runbook.md.');
        }

        return $key;
    }

    /**
     * Writes records to $out (an open file handle) and returns a function
     * that appends records, plus one that finishes the file.
     *
     * @param  resource  $out
     * @return array{write: callable(string, string): void, finish: callable(): void}
     */
    public static function writer($out, string $key): array
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($out, self::MAGIC.$header);
        $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        if ($deflate === false) {
            throw new RuntimeException('Compression is not available.');
        }
        $pending = '';

        $seal = function (string $plain, int $tag) use (&$state, $out): void {
            $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $plain, '', $tag);
            fwrite($out, pack('N', strlen($cipher)).$cipher);
        };

        $write = function (string $type, string $payload) use ($deflate, &$pending, $seal): void {
            $pending .= (string) deflate_add($deflate, $type.pack('N', strlen($payload)).$payload, ZLIB_NO_FLUSH);
            while (strlen($pending) >= self::CHUNK) {
                $seal(substr($pending, 0, self::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                $pending = substr($pending, self::CHUNK);
            }
        };

        $finish = function () use ($deflate, &$pending, $seal): void {
            $pending .= (string) deflate_add($deflate, '', ZLIB_FINISH);
            while (strlen($pending) > self::CHUNK) {
                $seal(substr($pending, 0, self::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                $pending = substr($pending, self::CHUNK);
            }
            $seal($pending, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            $pending = '';
        };

        return ['write' => $write, 'finish' => $finish];
    }

    /**
     * The records of a backup, in order. Throws on a wrong key, a changed
     * byte or a file that stops before its final chunk.
     *
     * @param  resource  $in
     * @return Generator<int, array{0: string, 1: string}> [type, payload]
     */
    public static function read($in, string $key): Generator
    {
        $magic = fread($in, strlen(self::MAGIC));
        if ($magic !== self::MAGIC) {
            throw new RuntimeException('This is not a Lumora backup file.');
        }
        $header = (string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);
        if ($inflate === false) {
            throw new RuntimeException('Decompression is not available.');
        }

        $buffer = '';
        $final = false;
        while (! $final) {
            $length = fread($in, 4);
            if ($length === false || strlen($length) < 4) {
                throw new RuntimeException('The backup file stops before its end: it is incomplete.');
            }
            $size = unpack('N', $length)[1] ?? 0;
            $cipher = $size > 0 ? (string) fread($in, $size) : '';
            if (strlen($cipher) < $size) {
                throw new RuntimeException('The backup file stops before its end: it is incomplete.');
            }
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
            if ($opened === false) {
                throw new RuntimeException('The backup can’t be decrypted: the key is wrong or the file was changed.');
            }
            [$plain, $tag] = $opened;
            $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;

            $buffer .= (string) inflate_add($inflate, $plain, $final ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
            while (strlen($buffer) >= 5) {
                $recordLength = unpack('N', substr($buffer, 1, 4))[1] ?? 0;
                if (strlen($buffer) < 5 + $recordLength) {
                    break;
                }
                yield [$buffer[0], substr($buffer, 5, $recordLength)];
                $buffer = substr($buffer, 5 + $recordLength);
            }
        }

        if ($buffer !== '' || ! feof($in) && fread($in, 1) !== '') {
            throw new RuntimeException('The backup file has unexpected data after its end.');
        }
    }
}
