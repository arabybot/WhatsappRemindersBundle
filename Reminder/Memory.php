<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Reminder;

use App\Utils\FileHelper;

/**
 * What was already sent, in one file in Kimai's data directory, so that nobody is reminded twice of the same thing.
 */
final class Memory
{
    private const FILE = 'whatsapp-reminders.json';
    /** A message that was refused is tried again this many times in all, once in each run. */
    private const TRIES = 3;
    private const DAYS = 30;

    /** @var array<string, array{tries: int, last: int}> */
    private array $kept = [];
    /** @var resource|null */
    private $file = null;

    public function __construct(private readonly FileHelper $files)
    {
    }

    /**
     * @return bool false when another run is still at work
     */
    public function open(): bool
    {
        $file = fopen($this->files->getDataDirectory() . self::FILE, 'c+');

        if ($file === false) {
            throw new \RuntimeException('The file ' . self::FILE . ' in Kimai\'s data directory cannot be written.');
        }

        if (!flock($file, LOCK_EX | LOCK_NB)) {
            fclose($file);

            return false;
        }

        $read = json_decode((string) stream_get_contents($file), true);
        /** @var array<string, array{tries: int, last: int}> $kept */
        $kept = \is_array($read) ? $read : [];
        $this->kept = array_filter($kept, static fn (array $one): bool => $one['last'] > time() - self::DAYS * 86400);
        $this->file = $file;

        return true;
    }

    public function isDone(string $key): bool
    {
        return ($this->kept[$key]['tries'] ?? 0) >= self::TRIES;
    }

    /**
     * Written after every message, so that a run that is stopped in the middle does not send again.
     */
    public function note(string $key, Outcome $outcome): void
    {
        $tries = $outcome === Outcome::Refused ? ($this->kept[$key]['tries'] ?? 0) + 1 : self::TRIES;
        $this->kept[$key] = ['tries' => $tries, 'last' => time()];

        if ($this->file !== null) {
            rewind($this->file);
            ftruncate($this->file, 0);
            fwrite($this->file, json_encode($this->kept, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            fflush($this->file);
        }
    }

    public function close(): void
    {
        if ($this->file !== null) {
            flock($this->file, LOCK_UN);
            fclose($this->file);
            $this->file = null;
        }
    }
}
