<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Tasks;

/**
 * Changes one of Keyring's published options, leaving a value the
 * application chose itself alone.
 */
abstract class KeyringConfigTask extends Task
{
    protected function replaceKeyringOption(string $option, string $from, string $to): bool
    {
        $path = config_path('keyring.php');

        if (! $this->filesystem->exists($path)) {
            $this->error('config/keyring.php not found.');

            return false;
        }

        $contents = $this->filesystem->get($path);

        if (preg_match('/^    \''.preg_quote($option, '/').'\'\s*=>\s*(.+),$/m', $contents, $matches) !== 1) {
            $this->error("Could not find the [{$option}] option in config/keyring.php.");

            return false;
        }

        if ($matches[1] !== $from) {
            return true;
        }

        return $this->filesystem->put($path, str_replace($matches[0], "    '{$option}' => {$to},", $contents)) !== false;
    }
}
