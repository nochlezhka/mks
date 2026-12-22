<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Config\DamaDoctrineTestConfig;

return static function (DamaDoctrineTestConfig $damaDoctrineTest): void {
    $damaDoctrineTest
        ->enableStaticConnection(true)
        ->enableStaticMetaDataCache(true)
        ->enableStaticQueryCache(true)
    ;
};
