<?php

namespace Tests;

use App\Services\PayrollStatutoryEngine;
use PHPUnit\Framework\TestCase;

class PayrollStatutoryEngineTest extends TestCase
{
    public function testPfCeilingIsFifteenThousandBeforeRevision(): void
    {
        $result = $this->engine('2026-09-16')->calculate($this->input('2026-09-16', [
            'salary' => ['basic' => 30000, 'da' => 10000, 'hra' => 0],
        ]));

        $this->assertTrue($result['pf_applicable']);
        $this->assertEquals(1800.0, $result['pf_employee']);
    }

    public function testPfCeilingIsTwentyFiveThousandFromSeventeenSeptember2026(): void
    {
        $result = $this->engine('2026-09-17')->calculate($this->input('2026-09-17', [
            'salary' => ['basic' => 30000, 'da' => 10000, 'hra' => 0],
        ]));

        $this->assertTrue($result['pf_applicable']);
        $this->assertEquals(3000.0, $result['pf_employee']);
        $this->assertEquals(25000.0 * 0.0833, $result['eps_employer']);
    }

    public function testCodeWagesAddsBackExcludedShareOverFiftyPercent(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'salary' => ['basic' => 10000, 'da' => 0, 'hra' => 20000],
            'establishment' => ['bonus_percent' => 8.33, 'bonus_annual_only' => true],
        ]));

        $this->assertEquals(15000.0, $result['code_wages']);
        $this->assertEquals(5000.0, $result['code_wages_add_back']);
        $this->assertStringContainsString('50%', implode(' ', $result['reasons']));
    }

    public function testEsiIsOffForMinesUnlessOverride(): void
    {
        $off = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'establishment_type' => 'mine',
                'esi_override' => false,
                'esi_registered' => true,
                'employee_count' => 40,
            ],
            'salary' => ['basic' => 15000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertFalse($off['esi_applicable']);
        $this->assertEquals(0.0, $off['esi_employee']);

        $on = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'establishment_type' => 'mine',
                'esi_override' => true,
                'esi_registered' => true,
                'employee_count' => 40,
            ],
            'salary' => ['basic' => 15000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertTrue($on['esi_applicable']);
        $this->assertEquals(112.5, $on['esi_employee']);
        $this->assertEquals(487.5, $on['esi_employer']);
    }

    public function testProprietorAndPartnerAreExcluded(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'employee' => ['employment_type' => 'excluded_owner', 'join_date' => '2018-01-01'],
        ]));

        $this->assertTrue($result['skipped']);
        $this->assertFalse($result['pf_applicable']);
        $this->assertEquals(0.0, $result['net_pay']);
        $this->assertStringContainsString('not employees', implode(' ', $result['reasons']));
    }

    public function testFactoryEsiAppliesAtTenPlusEmployees(): void
    {
        $below = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'establishment_type' => 'commercial',
                'esi_registered' => false,
                'pf_registered' => true,
                'employee_count' => 9,
            ],
            'salary' => ['basic' => 18000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertFalse($below['esi_applicable']);

        $at = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'establishment_type' => 'commercial',
                'esi_registered' => false,
                'pf_registered' => true,
                'employee_count' => 10,
            ],
            'salary' => ['basic' => 18000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertTrue($at['esi_applicable']);
        $this->assertEquals(135.0, $at['esi_employee']);
    }

    public function testGratuityFixedTermAfterOneYearVersusPermanentFive(): void
    {
        $fte = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'employee' => [
                'employment_type' => 'fixed_term',
                'join_date' => '2025-10-01',
            ],
            'salary' => ['basic' => 20000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertTrue($fte['gratuity_applicable']);
        $this->assertTrue($fte['gratuity_eligible']);
        $this->assertGreaterThan(0, $fte['gratuity_accrual']);

        $perm = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'employee' => [
                'employment_type' => 'permanent',
                'join_date' => '2025-10-01',
            ],
            'salary' => ['basic' => 20000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertTrue($perm['gratuity_applicable']);
        $this->assertFalse($perm['gratuity_eligible']);
    }

    public function testFactoryCalculatesPfAndEsiWithoutRegistrationFlags(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'establishment_type' => 'factory',
                'pf_registered' => false,
                'esi_registered' => false,
                'gratuity_registered' => false,
                'employee_count' => 2,
            ],
            'salary' => ['basic' => 18000, 'da' => null, 'hra' => 0],
        ]));

        $this->assertTrue($result['pf_applicable']);
        $this->assertGreaterThan(0, $result['pf_employee']);
        $this->assertTrue($result['esi_applicable']);
        $this->assertGreaterThan(0, $result['esi_employee']);
    }

    public function testEstablishmentDaPercentFillsBlankEmployeeDa(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'da_mode' => 'percent',
                'da_percent' => 25,
            ],
            'salary' => ['basic' => 20000, 'da' => null, 'hra' => 0],
        ]));

        $this->assertEquals(5000.0, $result['da']);
        $this->assertStringContainsString('DA ₹5,000.00', implode(' ', $result['reasons']));
    }

    public function testRajasthanProfessionalTaxIsZero(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'salary' => ['basic' => 50000, 'da' => 0, 'hra' => 0],
        ]));
        $this->assertEquals(0.0, $result['professional_tax']);
        $this->assertEquals(0.0, $result['lwf']);
        $this->assertStringContainsString('not levied', implode(' ', $result['reasons']));
    }

    public function testBonusPercentIsCappedAtTwenty(): void
    {
        $result = $this->engine('2026-10-31')->calculate($this->input('2026-10-31', [
            'establishment' => [
                'bonus_percent' => 25,
                'bonus_annual_only' => true,
                'employee_count' => 25,
                'pf_registered' => true,
            ],
            'salary' => ['basic' => 15000, 'da' => 0, 'hra' => 0],
        ]));

        $this->assertEquals(1400.0, $result['bonus_accrual']);
        $this->assertEquals(0.0, $result['bonus_paid']);
        $this->assertStringContainsString('20.00%', implode(' ', $result['reasons']));
    }

    private function engine(string $asOf): PayrollStatutoryEngine
    {
        return PayrollStatutoryEngine::forDate($asOf);
    }

    /**
     * @param array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    private function input(string $asOf, array $overrides = []): array
    {
        $base = [
            'as_of' => $asOf,
            'establishment' => [
                'legal_form' => 'company',
                'establishment_type' => 'factory',
                'state' => 'RJ',
                'pf_registered' => true,
                'esi_registered' => true,
                'gratuity_registered' => true,
                'esi_override' => false,
                'employee_count' => 25,
                'da_mode' => 'percent',
                'da_percent' => 0,
                'bonus_percent' => 8.33,
                'bonus_annual_only' => true,
            ],
            'employee' => [
                'employment_type' => 'permanent',
                'is_disabled' => false,
                'pf_on_actuals' => false,
                'join_date' => '2018-01-01',
            ],
            'salary' => [
                'basic' => 20000,
                'da' => 0,
                'hra' => 4000,
                'conveyance' => 0,
                'retaining_allowance' => 0,
                'other_allowances' => 0,
            ],
            'run' => [
                'overtime_hours' => 0,
                'lop_days' => 0,
                'calendar_days' => 31,
            ],
        ];
        foreach ($overrides as $key => $value) {
            $base[$key] = is_array($value) && isset($base[$key]) && is_array($base[$key])
                ? array_merge($base[$key], $value)
                : $value;
        }
        return $base;
    }
}
