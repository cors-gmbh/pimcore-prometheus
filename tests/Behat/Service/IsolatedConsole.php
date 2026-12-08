<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 *
 */

namespace CORS\Bundle\PrometheusBundle\Behat\Service;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs a console application inside the Behat process without the console state of Behat itself. Behat is a console
 * application, too: its `-v`/`-vvv` exports SHELL_VERBOSITY to the process, which Application::configureIO() applies to
 * every command line that names no verbosity of its own, and it sets COLUMNS, which decides where SymfonyStyle wraps.
 * Here a command runs with exactly the verbosity of its own input and a fixed width, and the variables are restored
 * afterwards, so Behat keeps its own verbosity.
 */
final class IsolatedConsole
{
    /**
     * Wide enough that SymfonyStyle wraps no line of the commands under test.
     */
    private const int COLUMNS = 9999;

    public static function run(Application $application, InputInterface $input, OutputInterface $output): int
    {
        $saved = self::save(['SHELL_VERBOSITY', 'COLUMNS']);

        try {
            self::set('SHELL_VERBOSITY', null);
            self::set('COLUMNS', (string) self::COLUMNS);

            return $application->run($input, $output);
        } finally {
            foreach ($saved as $name => $value) {
                self::restore($name, $value);
            }
        }
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, array{env: mixed, server: mixed, getenv: string|false, inEnv: bool, inServer: bool}>
     */
    private static function save(array $names): array
    {
        $saved = [];

        foreach ($names as $name) {
            $saved[$name] = [
                'env' => $_ENV[$name] ?? null,
                'server' => $_SERVER[$name] ?? null,
                'getenv' => getenv($name),
                'inEnv' => array_key_exists($name, $_ENV),
                'inServer' => array_key_exists($name, $_SERVER),
            ];
        }

        return $saved;
    }

    private static function set(string $name, ?string $value): void
    {
        if (null === $value) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }

        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }

    /**
     * @param array{env: mixed, server: mixed, getenv: string|false, inEnv: bool, inServer: bool} $value
     */
    private static function restore(string $name, array $value): void
    {
        if ($value['inEnv']) {
            $_ENV[$name] = $value['env'];
        } else {
            unset($_ENV[$name]);
        }

        if ($value['inServer']) {
            $_SERVER[$name] = $value['server'];
        } else {
            unset($_SERVER[$name]);
        }

        putenv(false === $value['getenv'] ? $name : $name . '=' . $value['getenv']);
    }
}
