<?php

namespace App\Repositories;

use App\Core\Database;
use App\Support\DispatchSchema;
use App\Support\TableSchema;

/**
 * Bounded lookups for the new-rep briefing. Order/dispatch history is aggregated
 * in one GROUP BY so the query count does not grow with dispatch volume.
 */
class BriefingRepository
{
    private Database $database;

    public function __construct()
    {
        $this->database = new Database();
    }

    public function party(int $partyId): ?array
    {
        $credit = TableSchema::hasColumn('parties', 'credit_limit')
            ? 'credit_limit'
            : 'NULL AS credit_limit';

        return $this->database->fetch(
            "SELECT id, name, phone, email, address, {$credit} FROM parties WHERE id = ?",
            [$partyId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function contacts(int $partyId): array
    {
        if (!TableSchema::hasTable('crm_contacts')) {
            return [];
        }

        $order = TableSchema::hasColumn('crm_contacts', 'is_primary')
            ? 'c.is_primary DESC, c.name ASC'
            : 'c.name ASC';

        return $this->database->fetchAll(
            "SELECT c.*
             FROM crm_contacts c
             WHERE c.party_id = ?
             ORDER BY {$order}",
            [$partyId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function currentCompetitors(int $partyId): array
    {
        if (!TableSchema::hasTable('crm_competitor_positions')) {
            return [];
        }

        return $this->database->fetchAll(
            "SELECT competitor_name, "
            . TableSchema::columnExpr('crm_competitor_positions', ['grade_code'], '', 'grade_code') . ", "
            . TableSchema::columnExpr('crm_competitor_positions', ['estimated_share_pct'], '', 'estimated_share_pct') . ", "
            . TableSchema::columnExpr('crm_competitor_positions', ['reason_code'], '', 'reason_code') . ", "
            . TableSchema::columnExpr('crm_competitor_positions', ['reason_note'], '', 'reason_note') . ", "
            . TableSchema::columnExpr('crm_competitor_positions', ['intelligence_type'], '', 'intelligence_type') . "
             FROM crm_competitor_positions
             WHERE party_id = ?"
            . (TableSchema::hasColumn('crm_competitor_positions', 'is_current') ? ' AND is_current = 1' : '') . "
             ORDER BY competitor_name, grade_code",
            [$partyId]
        );
    }

    /**
     * Open and escalated issues plus a capped slice of resolved history.
     *
     * @return list<array<string,mixed>>
     */
    public function issues(int $partyId, int $resolvedLimit): array
    {
        if (!TableSchema::hasTable('crm_account_issues')) {
            return [];
        }
        $cap = max(30, (int)$resolvedLimit);
        $orderBits = [];
        if (TableSchema::hasColumn('crm_account_issues', 'status')) {
            $orderBits[] = "FIELD(status, 'open', 'escalated', 'resolved')";
        }
        $orderBits[] = TableSchema::hasColumn('crm_account_issues', 'raised_on')
            ? 'raised_on DESC'
            : 'id DESC';
        $orderBits[] = 'id DESC';
        $order = implode(', ', $orderBits);

        return $this->database->fetchAll(
            "SELECT *
             FROM crm_account_issues
             WHERE party_id = ?
             ORDER BY {$order}
             LIMIT {$cap}",
            [$partyId]
        );
    }

    public function lastVisit(int $partyId): ?array
    {
        if (!TableSchema::hasTable('crm_visits')) {
            return null;
        }

        $ownerJoin = TableSchema::leftJoinIfColumn(
            'crm_visits',
            'visited_by_user_id',
            'users',
            'u',
            'u.id = v.visited_by_user_id'
        );
        $cols = [
            'v.id',
            TableSchema::columnExpr('crm_visits', ['visit_date'], 'v', 'visit_date'),
            TableSchema::columnExpr('crm_visits', ['purpose'], 'v', 'purpose'),
            TableSchema::columnExpr('crm_visits', ['outcome'], 'v', 'outcome'),
            TableSchema::columnExpr('crm_visits', ['next_planned_touchpoint'], 'v', 'next_planned_touchpoint'),
            TableSchema::columnExpr('crm_visits', ['next_action'], 'v', 'next_action'),
            TableSchema::columnExpr('crm_visits', ['no_followup_needed'], 'v', 'no_followup_needed'),
            'u.name AS visited_by_name',
        ];
        $order = TableSchema::hasColumn('crm_visits', 'visit_date')
            ? 'v.visit_date DESC, v.id DESC'
            : 'v.id DESC';

        return $this->database->fetch(
            "SELECT " . implode(', ', $cols) . "
             FROM crm_visits v
             {$ownerJoin}
             WHERE v.party_id = ?
             ORDER BY {$order}
             LIMIT 1",
            [$partyId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function visitContacts(int $visitId): array
    {
        if (!TableSchema::hasTable('crm_visit_contacts') || !TableSchema::hasTable('crm_contacts')) {
            return [];
        }

        return $this->database->fetchAll(
            "SELECT c.name, c.role
             FROM crm_visit_contacts vc
             JOIN crm_contacts c ON c.id = vc.contact_id
             WHERE vc.visit_id = ?
             ORDER BY c.name",
            [$visitId]
        );
    }

    /**
     * Last N calendar months of dispatched tonnes, one row per grade.
     *
     * @return list<array<string,mixed>>
     */
    public function orderPattern(int $partyId, string $from, string $to): array
    {
        $active = DispatchSchema::activeDispatchWhere('d');

        return $this->database->fetchAll(
            "SELECT UPPER(p.code) AS grade_code,
                    SUM(" . DispatchSchema::tonnesExpr('d', 'o') . ") AS tonnes
             FROM dispatches d
             JOIN orders o ON o.id = d.order_id
             JOIN products p ON p.id = o.product_id
             WHERE o.party_id = ?
               AND d.dispatch_date >= ? AND d.dispatch_date < ?
               AND p.code IS NOT NULL AND p.code <> ''
               AND {$active}
             GROUP BY UPPER(p.code)
             ORDER BY tonnes DESC, grade_code",
            [$partyId, $from, $to]
        );
    }

    public function forecastPeriod(string $yearMonth): ?array
    {
        if (!TableSchema::hasTable('forecast_periods')) {
            return null;
        }

        return $this->database->fetch(
            "SELECT id, period_month, status FROM forecast_periods WHERE period_month = ?",
            [$yearMonth]
        );
    }

    /** @return list<array<string,mixed>> */
    public function forecastActuals(int $periodId, int $partyId): array
    {
        if (!TableSchema::hasTable('forecast_actuals')) {
            return [];
        }

        $stored = $this->database->fetchAll(
            "SELECT grade_code, forecast_low, forecast_high, actual_tonnes, variance_vs_midpoint, as_of
             FROM forecast_actuals
             WHERE period_id = ? AND party_id = ?
             ORDER BY grade_code",
            [$periodId, $partyId]
        );
        if ($stored !== [] || !TableSchema::hasTable('forecast_lines')) {
            return $stored;
        }

        $period = $this->database->fetch(
            "SELECT period_month FROM forecast_periods WHERE id = ?",
            [$periodId]
        );
        $yearMonth = (string)($period['period_month'] ?? '');
        if ($yearMonth === '') {
            return [];
        }
        $from = $yearMonth . '-01';
        $to = (new \DateTimeImmutable($from))->modify('first day of next month')->format('Y-m-d');
        $active = DispatchSchema::activeDispatchWhere('d');
        $lines = $this->database->fetchAll(
            "SELECT l.grade_code, l.qty_low_tonnes, l.qty_high_tonnes,
                    COALESCE((
                        SELECT SUM(" . DispatchSchema::tonnesExpr('d', 'o') . ")
                        FROM dispatches d
                        JOIN orders o ON o.id = d.order_id
                        JOIN products p ON p.id = o.product_id
                        WHERE o.party_id = l.party_id
                          AND UPPER(p.code) = UPPER(l.grade_code)
                          AND d.dispatch_date >= ? AND d.dispatch_date < ?
                          AND {$active}
                    ), 0) AS actual_tonnes
             FROM forecast_lines l
             WHERE l.period_id = ? AND l.party_id = ?
             ORDER BY l.grade_code",
            [$from, $to, $periodId, $partyId]
        );
        $out = [];
        foreach ($lines as $line) {
            $low = (float)$line['qty_low_tonnes'];
            $high = (float)$line['qty_high_tonnes'];
            $actual = (float)$line['actual_tonnes'];
            $out[] = [
                'grade_code' => strtoupper((string)$line['grade_code']),
                'forecast_low' => $low,
                'forecast_high' => $high,
                'actual_tonnes' => $actual,
                'variance_vs_midpoint' => round($actual - (($low + $high) / 2), 2),
                'as_of' => null,
            ];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function openDeals(int $partyId): array
    {
        if (!TableSchema::hasTable('crm_deals')) {
            return [];
        }
        $where = ['party_id = ?'];
        if (TableSchema::hasColumn('crm_deals', 'deleted_at')) {
            $where[] = 'deleted_at IS NULL';
        }
        if (TableSchema::hasColumn('crm_deals', 'status')) {
            $where[] = "`status` = 'active'";
        }

        return $this->database->fetchAll(
            "SELECT id, title, stage, " . (TableSchema::hasColumn('crm_deals', 'status') ? 'status' : "'active' AS status") . ",
                    " . (TableSchema::hasColumn('crm_deals', 'stage_entered_at') ? 'stage_entered_at' : 'created_at AS stage_entered_at') . "
             FROM crm_deals
             WHERE " . implode(' AND ', $where) . "
             ORDER BY stage DESC, id DESC",
            [$partyId]
        );
    }

    public function partyOutstanding(int $partyId): float
    {
        if (TableSchema::hasTable('ledger_outstanding') && TableSchema::hasTable('data_feed_runs')) {
            $contributing = $this->database->fetch(
                "SELECT COUNT(*) AS n
                 FROM data_feed_runs
                 WHERE feed_key = 'ledger' AND status = 'completed' AND business_date IS NOT NULL"
            );
            if ((int)($contributing['n'] ?? 0) > 0) {
                $ledger = $this->database->fetch(
                    "SELECT COALESCE(SUM(lo.outstanding_amount), 0) AS total
                     FROM ledger_outstanding lo
                     INNER JOIN (
                         SELECT company_id, MAX(business_date) AS business_date
                         FROM data_feed_runs
                         WHERE feed_key = 'ledger' AND status = 'completed' AND business_date IS NOT NULL
                         GROUP BY company_id
                     ) latest ON latest.company_id = lo.company_id AND latest.business_date = lo.business_date
                     WHERE lo.party_id = ?",
                    [$partyId]
                );

                return round((float)($ledger['total'] ?? 0), 2);
            }
        }

        if (!TableSchema::hasTable('crm_receivable_entries')) {
            return 0.0;
        }

        $rows = $this->database->fetchAll(
            "SELECT entry_type, SUM(amount) AS total
             FROM crm_receivable_entries
             WHERE party_id = ?
             GROUP BY entry_type",
            [$partyId]
        );
        $invoice = 0.0;
        $payment = 0.0;
        $adjustment = 0.0;
        foreach ($rows as $row) {
            if ($row['entry_type'] === 'invoice') {
                $invoice = (float)$row['total'];
            } elseif ($row['entry_type'] === 'payment') {
                $payment = (float)$row['total'];
            } else {
                $adjustment += (float)$row['total'];
            }
        }

        return round($invoice - $payment + $adjustment, 2);
    }

    public function oldestLedgerAsOf(): ?string
    {
        if (!TableSchema::hasTable('data_feed_runs')) {
            return null;
        }
        $row = $this->database->fetch(
            "SELECT MIN(latest.as_of) AS ledger_as_of
             FROM (
                 SELECT company_id, MAX(as_of) AS as_of
                 FROM data_feed_runs
                 WHERE feed_key = 'ledger' AND status = 'completed' AND as_of IS NOT NULL
                 GROUP BY company_id
             ) latest"
        );

        return ($row['ledger_as_of'] ?? null) !== null ? (string)$row['ledger_as_of'] : null;
    }
}
