<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

/*
 * Settings come from phpunit.dist.xml and real environment variables, not from .env files.
 *
 * Before the tests run, the test database is created if it is missing and all migrations
 * are applied. Migrations also add reference data and the "admin" user, which the tests use.
 * Set MKS_TEST_SKIP_DB_SETUP=1 to skip this step.
 */

if ($_SERVER['APP_ENV'] !== 'test') {
    throw new LogicException('Tests must run with APP_ENV=test.');
}

// Tests write to the database: refuse to run against anything but a dedicated test database
$databaseName = $_ENV['DB_NAME'] ?? $_SERVER['DB_NAME'] ?? getenv('DB_NAME');
if (!\is_string($databaseName) || !str_ends_with($databaseName, '_test')) {
    throw new LogicException(\sprintf('Tests must use a database whose name ends with "_test", got "%s".', $databaseName));
}

(new Filesystem())->remove(dirname(__DIR__).'/var/cache/test');

if (!filter_var($_SERVER['MKS_TEST_SKIP_DB_SETUP'] ?? getenv('MKS_TEST_SKIP_DB_SETUP'), FILTER_VALIDATE_BOOL)) {
    $kernel = new Kernel('test', false);
    $application = new Application($kernel);
    $application->setAutoExit(false);

    $commands = [
        ['command' => 'doctrine:database:create', '--if-not-exists' => true],
        ['command' => 'doctrine:migrations:migrate', '--allow-no-migration' => true],
    ];
    foreach ($commands as $command) {
        $input = new ArrayInput($command);
        $input->setInteractive(false);
        $output = new BufferedOutput();
        if ($application->run($input, $output) !== 0) {
            throw new RuntimeException(sprintf("Test database setup failed (%s):\n%s", $command['command'], $output->fetch()));
        }
    }

    $kernel->shutdown();
}
