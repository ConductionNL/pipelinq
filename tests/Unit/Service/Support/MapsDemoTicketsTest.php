<?php

/**
 * Unit tests for the MapsDemoTickets trait.
 *
 * Covers how the demo seed file's legacy request and contactmoment field names
 * are renamed onto the unified ticket fields, how a contactmoment status is
 * derived from its outcome, and how the ticket type is stamped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude unit test of shared plumbing, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\MapsDemoTickets;
use OCA\Pipelinq\Service\TicketService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class MapsDemoTicketsTest extends TestCase
{
    /**
     * Map definitions with a host that holds the trait and its own constants.
     *
     * @param array $definitions The raw seed definitions.
     *
     * @return array The ticket-shaped definitions.
     */
    private function map(array $definitions): array
    {
        $host = new class {
            use MapsDemoTickets;

            private const SECTIONS = [
                'clients' => ['client_schema', 'name', null],
                'requests' => ['ticket_schema', 'title', TicketService::TYPE_REQUEST],
                'contactmomenten' => ['ticket_schema', 'title', TicketService::TYPE_CONTACTMOMENT],
            ];

            private const TICKET_FIELD_MAP = [
                TicketService::TYPE_REQUEST => ['requestedAt' => 'occurredAt'],
                TicketService::TYPE_CONTACTMOMENT => ['subject' => 'title', 'contactedAt' => 'occurredAt'],
            ];

            private const OUTCOME_STATUS = ['handled' => 'resolved', 'transferred' => 'closed'];

            public function run(array $definitions): array
            {
                return $this->mapDefinitionsToTickets($definitions);
            }
        };

        return $host->run($definitions);
    }

    public function testARequestIsRenamedAndTyped(): void
    {
        $result = $this->map(['requests' => [['data' => ['title' => 'T', 'requestedAt' => '2026-01-01']]]]);

        $this->assertSame(
            ['title' => 'T', 'occurredAt' => '2026-01-01', 'ticketType' => TicketService::TYPE_REQUEST],
            $result['requests'][0]['data']
        );
    }

    public function testAContactmomentGetsItsStatusFromTheOutcome(): void
    {
        $result = $this->map(['contactmomenten' => [['data' => ['subject' => 'S', 'outcome' => 'transferred']]]]);

        $data = $result['contactmomenten'][0]['data'];
        $this->assertSame('closed', $data['status']);
        $this->assertSame('S', $data['title']);
        $this->assertArrayNotHasKey('subject', $data);
        $this->assertSame(TicketService::TYPE_CONTACTMOMENT, $data['ticketType']);
    }

    public function testAnUnknownOrMissingOutcomeIsNew(): void
    {
        $result = $this->map(
            ['contactmomenten' => [['data' => ['outcome' => 'weird']], ['data' => []]]]
        );

        $this->assertSame('new', $result['contactmomenten'][0]['data']['status']);
        $this->assertSame('new', $result['contactmomenten'][1]['data']['status']);
    }

    public function testAStatusThatIsAlreadySetIsKept(): void
    {
        $result = $this->map(['contactmomenten' => [['data' => ['status' => 'open', 'outcome' => 'handled']]]]);

        $this->assertSame('open', $result['contactmomenten'][0]['data']['status']);
    }

    public function testASectionWithoutATicketTypeIsLeftAlone(): void
    {
        $clients = ['clients' => [['data' => ['name' => 'Acme', 'requestedAt' => 'x']]]];

        $this->assertSame($clients, $this->map($clients));
    }

    public function testAMissingSectionIsSkipped(): void
    {
        $this->assertSame([], $this->map([]));
    }

    public function testADefinitionWithoutDataGetsOnlyTheTicketType(): void
    {
        $result = $this->map(['requests' => [[]]]);

        $this->assertSame(['ticketType' => TicketService::TYPE_REQUEST], $result['requests'][0]['data']);
    }
}
