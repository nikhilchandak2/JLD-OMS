<?php

namespace Tests;

use App\Core\Database;
use App\Repositories\DataFeedRunRepository;
use App\Services\DataFreshnessService;
use App\Support\TableSchema;
use DateTimeImmutable;
use DateTimeZone;

class DataFreshnessServiceTest extends DataFeedTestCase
{
    public function testGroupBannersMatchSingleReadsWithConstantQueryCountAndNoStaleCache(): void
    {
        $now = new DateTimeImmutable('2026-08-21 19:00:00', new DateTimeZone('Asia/Kolkata'));
        $this->activateOnlyLedgerFeeds($this->companyId);
        $runs = new DataFeedRunRepository();
        foreach (['2026-08-21', '2026-08-20', '2026-08-21', '2026-08-18'] as $i => $date) {
            $ids[] = $runs->create([
                'feed_key' => 'ledger', 'company_id' => $this->companyId, 'business_date' => $date,
                'file_hash' => hash('sha256', 'fixture' . $i), 'uploaded_at' => $date . ' 09:00:00',
                'original_filename' => 'preview.csv', 'status' => 'completed', 'as_of' => $date . ' 09:00:00',
            ]);
        }
        $expected = $this->freshness->bannerPayload('ledger', null, true, $now);
        self::assertSame($ids[2], $expected['entities'][0]['run_id']);
        self::assertSame($expected, $this->freshness->groupBanners($now)['ledger']);
        $runs->markSuperseded($ids[2]);
        self::assertSame($ids[0], $this->freshness->groupBanners($now)['ledger']['entities'][0]['run_id']);

        for ($i = 0; $i < 8; ++$i) {
            $this->createCompany();
        }
        $this->freshness->groupBanners($now); // Provision new companies before timing steady-state reads.
        Database::beginCountingQueries();
        try {
            $both = $this->freshness->groupBanners($now);
        } finally {
            $queries = Database::takeQueryCount();
        }
        self::assertLessThanOrEqual(4, $queries);
        foreach (['ledger', 'dispatch_day_file'] as $key) {
            self::assertSame($this->freshness->bannerPayload($key, null, true, $now), $both[$key]);
        }
        self::assertSame('missing_entity', $both['ledger']['state']);
        self::assertGreaterThanOrEqual(8, count($both['ledger']['missing_entities']));
    }

    public function testColumnMetadataIsFetchedOnlyOncePerTableUntilInvalidated(): void
    {
        TableSchema::forget();
        Database::beginCountingQueries();
        try {
            self::assertTrue(TableSchema::hasColumn('orders', 'id'));
            self::assertTrue(TableSchema::hasColumn('orders', 'ORDER_NO'));
            self::assertFalse(TableSchema::hasColumn('orders', 'not_an_order_column'));
            self::assertTrue(TableSchema::hasTable('orders'));
            TableSchema::forget();
            self::assertTrue(TableSchema::hasColumn('orders', 'id'));
        } finally {
            $queries = Database::takeQueryCount();
        }
        self::assertSame(2, $queries);
    }

    public function testGroupAsOfUsesOldestEntityAndNamesTheLagger(): void
    {
        $companyA = $this->companyId;
        $companyB = $this->createCompany();
        $this->activateOnlyLedgerFeeds($companyA, $companyB);
        $partyA = $this->createParty();
        $partyB = $this->createParty();
        $nameA = $this->database->fetch("SELECT name FROM parties WHERE id = ?", [$partyA])['name'];
        $nameB = $this->database->fetch("SELECT name FROM parties WHERE id = ?", [$partyB])['name'];

        $runA = $this->ingest->upload(
            'ledger',
            $companyA,
            '2026-08-21',
            'a.csv',
            $this->ledgerCsv([['party_name' => $nameA, 'outstanding_amount' => '10']]),
            $this->admin
        );
        $this->ingest->promote((int)$runA['run']['id'], $this->admin);

        $runB = $this->ingest->upload(
            'ledger',
            $companyB,
            '2026-08-19',
            'b.csv',
            $this->ledgerCsv([['party_name' => $nameB, 'outstanding_amount' => '20']]),
            $this->admin
        );
        $this->ingest->promote((int)$runB['run']['id'], $this->admin);

        $this->database->execute(
            "UPDATE data_feed_runs SET as_of = '2026-08-21 09:05:00' WHERE id = ?",
            [$runA['run']['id']]
        );
        $this->database->execute(
            "UPDATE data_feed_runs SET as_of = '2026-08-19 09:05:00' WHERE id = ?",
            [$runB['run']['id']]
        );

        $now = new DateTimeImmutable('2026-08-21 10:00:00', new DateTimeZone('Asia/Kolkata'));
        $group = $this->freshness->groupAsOf('ledger', $now);

        $this->assertSame('2026-08-19 09:05:00', $group['as_of']);
        $this->assertSame($companyB, (int)$group['lagging_entity']['company_id']);
        $this->assertSame(DataFreshnessService::STATE_STALE, $group['lagging_entity']['state']);
        $this->assertSame(DataFreshnessService::STATE_STALE, $group['state']);
        $this->assertSame([], $group['missing_entities']);
    }

    public function testGroupWithNoUploadsIsEmptyNotIncomplete(): void
    {
        $this->activateOnlyLedgerFeeds($this->companyId);

        $now = new DateTimeImmutable('2026-08-21 10:00:00', new DateTimeZone('Asia/Kolkata'));
        $payload = $this->freshness->bannerPayload('ledger', null, true, $now);

        $this->assertSame(DataFreshnessService::STATE_MISSING, $payload['state']);
        $this->assertStringContainsString('not been uploaded yet', strtolower($payload['message']));
        $this->assertStringNotContainsString('incomplete', strtolower($payload['message']));
        $this->assertStringNotContainsString('no contributing feed', strtolower($payload['message']));
    }

    public function testGroupAsOfReportsMissingEntityInsteadOfOmittingIt(): void
    {
        $companyA = $this->companyId;
        $companyB = $this->createCompany();
        $this->activateOnlyLedgerFeeds($companyA, $companyB);
        $partyA = $this->createParty();
        $nameA = $this->database->fetch("SELECT name FROM parties WHERE id = ?", [$partyA])['name'];

        $runA = $this->ingest->upload(
            'ledger',
            $companyA,
            '2026-08-21',
            'a.csv',
            $this->ledgerCsv([['party_name' => $nameA, 'outstanding_amount' => '10']]),
            $this->admin
        );
        $this->ingest->promote((int)$runA['run']['id'], $this->admin);

        $now = new DateTimeImmutable('2026-08-21 10:00:00', new DateTimeZone('Asia/Kolkata'));
        $group = $this->freshness->groupAsOf('ledger', $now);

        $missingIds = array_map(static fn($e) => (int)$e['company_id'], $group['missing_entities']);
        $this->assertContains($companyB, $missingIds);
        $this->assertSame(DataFreshnessService::STATE_MISSING_ENTITY, $group['state']);
        $this->assertNotNull($group['lagging_entity']);
        $payload = $this->freshness->bannerPayload('ledger', null, true, $now);
        $this->assertStringContainsString('incomplete', strtolower($payload['message']));
        $this->assertStringContainsString('has no uploaded file', strtolower($payload['message']));
    }

    public function testBannerTonesMatchTheThreeVisibleStates(): void
    {
        $fresh = $this->freshness->bannerPayload('ledger', $this->companyId, false);
        $this->assertSame('stale', $fresh['tone']);
        $this->assertStringContainsString('not been uploaded', strtolower($fresh['message']));

        $partyId = $this->createParty();
        $name = $this->database->fetch("SELECT name FROM parties WHERE id = ?", [$partyId])['name'];
        $run = $this->ingest->upload(
            'ledger',
            $this->companyId,
            '2026-08-21',
            'today.csv',
            $this->ledgerCsv([['party_name' => $name, 'outstanding_amount' => '1']]),
            $this->admin
        );
        $this->ingest->promote((int)$run['run']['id'], $this->admin);

        $nowFresh = new DateTimeImmutable('2026-08-21 08:30:00', new DateTimeZone('Asia/Kolkata'));
        $payloadFresh = $this->freshness->bannerPayload('ledger', $this->companyId, false, $nowFresh);
        $this->assertSame('fresh', $payloadFresh['tone']);

        $this->database->execute(
            "UPDATE data_feed_runs SET business_date = '2026-08-20', as_of = '2026-08-20 09:00:00' WHERE id = ?",
            [$run['run']['id']]
        );
        $nowLate = new DateTimeImmutable('2026-08-21 10:00:00', new DateTimeZone('Asia/Kolkata'));
        $payloadLate = $this->freshness->bannerPayload('ledger', $this->companyId, false, $nowLate);
        $this->assertSame('late', $payloadLate['tone']);

        $this->database->execute(
            "UPDATE data_feed_runs SET business_date = '2026-08-18', as_of = '2026-08-18 09:00:00' WHERE id = ?",
            [$run['run']['id']]
        );
        $payloadStale = $this->freshness->bannerPayload('ledger', $this->companyId, false, $nowLate);
        $this->assertSame('stale', $payloadStale['tone']);
    }

    private function activateOnlyLedgerFeeds(int ...$companyIds): void
    {
        $this->freshness->groupAsOf('ledger', new DateTimeImmutable('2026-08-21 10:00:00', new DateTimeZone('Asia/Kolkata')));
        $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
        $this->database->execute(
            "UPDATE data_feeds SET is_active = 0 WHERE feed_key = 'ledger' AND company_id NOT IN ({$placeholders})",
            $companyIds
        );
        $this->database->execute(
            "UPDATE data_feeds SET is_active = 1 WHERE feed_key = 'ledger' AND company_id IN ({$placeholders})",
            $companyIds
        );
    }
}
