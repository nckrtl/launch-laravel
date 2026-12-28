<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\Task;
use ParseError;
use PhpToken;

class UpdateUserModelTask extends Task
{
    private const string CLASS_DECLARATION = '/^((?:final\s+)?class\s+User\s+extends\s+Authenticatable)(?:\s+implements\s+([^{]+?))?(\s*\{)/m';

    private const string INTERFACE = 'Illuminate\\Contracts\\Auth\\MustVerifyEmail';

    private const string TRAIT = 'Keyring\\Concerns\\HasKeyring';

    public function run(): bool
    {
        $path = app_path('Models/User.php');

        if (! $this->filesystem->exists($path)) {
            $this->error('User model not found at '.$path);

            return false;
        }

        $contents = $this->filesystem->get($path);
        $updated = $this->adapt($contents);

        if ($updated === null) {
            $this->error("Could not adapt {$path}. Make the User model extend Authenticatable, implement ".self::INTERFACE.' and use '.self::TRAIT.', then run this setup again.');

            return false;
        }

        if ($updated !== $contents && $this->filesystem->put($path, $updated) === false) {
            $this->error('Failed to update User model.');

            return false;
        }

        $this->info('User model uses Keyring.');

        return true;
    }

    public function description(): string
    {
        return 'Adding Keyring to the User model';
    }

    /**
     * The model with Keyring's trait and verified emails, or null when it isn't
     * a model this task recognises.
     */
    private function adapt(string $contents): ?string
    {
        if (preg_match(self::CLASS_DECLARATION, $contents) !== 1) {
            return null;
        }

        foreach ([self::INTERFACE, self::TRAIT] as $class) {
            $contents = $this->import($contents, $class);

            if ($contents === null) {
                return null;
            }
        }

        $contents = (string) preg_replace_callback(self::CLASS_DECLARATION, function (array $matches): string {
            $interfaces = array_filter(array_map(trim(...), explode(',', $matches[2])));

            if (! in_array('MustVerifyEmail', $interfaces, true)) {
                $interfaces[] = 'MustVerifyEmail';
            }

            return $matches[1].' implements '.implode(', ', $interfaces).$matches[3];
        }, $contents, 1);

        $contents = $this->useTrait($contents);

        try {
            PhpToken::tokenize($contents, TOKEN_PARSE);
        } catch (ParseError) {
            return null;
        }

        return $contents;
    }

    /**
     * Import the class in alphabetical order, or null when its short name is
     * already taken by another import.
     */
    private function import(string $contents, string $class): ?string
    {
        $shortName = class_basename($class);
        $line = "use {$class};";

        // Laravel's own model has the interface commented out.
        $contents = (string) preg_replace('/^\/\/\s*'.preg_quote($line, '/').'\R/m', '', $contents);

        preg_match_all('/^use\s+([^;(]+);/m', $contents, $imports, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($imports as $import) {
            if ($import[1][0] === $class) {
                return $contents;
            }

            if (preg_match('/(?:\\\\|\s)'.$shortName.'$/', $import[1][0]) === 1) {
                return null;
            }
        }

        if ($imports === []) {
            return null;
        }

        foreach ($imports as $import) {
            if (strcasecmp($import[1][0], $class) > 0) {
                return substr_replace($contents, $line."\n", $import[0][1], 0);
            }
        }

        $last = $imports[array_key_last($imports)];

        return substr_replace($contents, "\n".$line, $last[0][1] + strlen($last[0][0]), 0);
    }

    private function useTrait(string $contents): string
    {
        $statement = $this->traitStatement($contents);

        if ($statement !== null && preg_match('/\bHasKeyring\b/', $statement['names']) === 1) {
            return $contents;
        }

        if ($statement !== null) {
            $traits = array_map(trim(...), explode(',', (string) preg_replace('/^use\s+/', '', $statement['names'])));
            $position = array_find_key($traits, fn (string $trait): bool => strcasecmp($trait, 'HasKeyring') > 0) ?? count($traits);
            array_splice($traits, $position, 0, 'HasKeyring');

            return substr_replace($contents, 'use '.implode(', ', $traits), $statement['start'], strlen($statement['names']));
        }

        return (string) preg_replace(self::CLASS_DECLARATION, "\$0\n    use HasKeyring;\n", $contents, 1);
    }

    /**
     * The model's first plain `use A, B;` statement, or the one that already
     * has Keyring's trait.
     *
     * @return array{names: string, start: int}|null
     */
    private function traitStatement(string $contents): ?array
    {
        preg_match(self::CLASS_DECLARATION, $contents, $class, PREG_OFFSET_CAPTURE);
        $bodyStart = $class[0][1] + strlen($class[0][0]);
        $depth = 0;
        $start = null;
        $first = null;

        foreach (PhpToken::tokenize($contents) as $token) {
            if ($token->pos < $bodyStart) {
                continue;
            }

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                $start = null;
            } elseif ($token->text === '}') {
                $depth--;
            } elseif ($depth === 0 && $token->is(T_USE)) {
                $start = $token->pos;
            } elseif ($depth === 0 && $token->text === ';' && $start !== null) {
                $statement = ['names' => substr($contents, $start, $token->pos - $start), 'start' => $start];

                if (preg_match('/\bHasKeyring\b/', $statement['names']) === 1) {
                    return $statement;
                }

                $first ??= $statement;
                $start = null;
            }

            if ($depth < 0) {
                break;
            }
        }

        return $first;
    }
}
