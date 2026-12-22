<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Service\DocxConverterInterface;
use App\Tests\Double\HtmlPassThroughDocxConverter;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Tests do not need LibreOffice, see tests/Double/HtmlPassThroughDocxConverter.php
    $services->set(DocxConverterInterface::class, HtmlPassThroughDocxConverter::class);
};
