<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

/**
 * Keyring's server and browser packages are released together and only tested
 * as a pair, so both are pinned to the same exact version.
 */
final class KeyringPackages
{
    public const string COMPOSER = 'keyring/keyring';

    public const string COMPOSER_VERSION = '0.8.2';

    public const string NODE = '@keyringjs/keyring';

    public const string NODE_VERSION = '0.8.2';
}
