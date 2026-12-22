<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ShelterRoom;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Shelter rooms admin: the standard pages work and there are no routes without a controller.
 */
final class ShelterRoomAdminTest extends AppWebTestCase
{
    public function testListAndCreatePagesOpen(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/app/shelterroom/list');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/app/shelterroom/create');
        self::assertResponseIsSuccessful();
    }

    public function testEditPageOpens(): void
    {
        $room = new ShelterRoom();
        $room->setNumber('101');
        $room->setMaxOccupants(4);
        $this->persist($room);
        $this->loginAsAdmin();

        $this->client->request('GET', \sprintf('/app/shelterroom/%d/edit', $room->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[value="101"]');
    }

    public static function removedRoutes(): iterable
    {
        yield 'save' => ['/app/shelterroom/save'];
        yield 'edit without id' => ['/app/shelterroom/edit'];
    }

    /**
     * These routes used to be registered without any controller method behind them
     * and returned 500
     */
    #[DataProvider('removedRoutes')]
    public function testRouteWithoutControllerDoesNotExist(string $url): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(404);
    }

    public function testExportIsDisabled(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/app/shelterroom/export');

        self::assertResponseStatusCodeSame(404);
    }
}
