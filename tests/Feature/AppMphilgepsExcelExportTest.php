<?php

namespace Tests\Feature;

use App\Models\AccountCode;
use App\Models\Office;
use App\Models\Ppmp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class AppMphilgepsExcelExportTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;
    protected User $superAdmin;
    protected User $admin;
    protected User $endUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = Office::create([
            'name' => 'Office of the Provincial Procurement Management Officer',
            'code' => 'PMO',
        ]);

        /** @var User $superAdmin */
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'office_id' => $this->office->id,
            'is_active' => true,
        ]);
        $this->superAdmin = $superAdmin;

        /** @var User $admin */
        $admin = User::factory()->create([
            'role' => 'admin',
            'office_id' => $this->office->id,
            'is_active' => true,
        ]);
        $this->admin = $admin;

        /** @var User $endUser */
        $endUser = User::factory()->create([
            'role' => 'end_user',
            'office_id' => $this->office->id,
            'is_active' => true,
        ]);
        $this->endUser = $endUser;
    }

    public function test_unauthenticated_and_non_admin_cannot_export_app_excel(): void
    {
        $this->postJson('/api/admin/reports/export-app-excel')->assertStatus(401);

        $this->actingAs($this->endUser)
            ->postJson('/api/admin/reports/export-app-excel')
            ->assertStatus(403);
    }

    public function test_admin_and_super_admin_export_preserves_exact_mphilgeps_template_and_neutralizes_formula_injection(): void
    {
        $mooeAccount = AccountCode::create([
            'code' => '5-02-03-020',
            'name' => 'Accountable Forms Expenses',
            'account_class' => 'Expenses',
            'full_description' => '5-02-03-020 • Accountable Forms Expenses',
            'is_active' => true,
        ]);

        $coAccount = AccountCode::create([
            'code' => '5-06-04-050',
            'name' => 'Machinery and Equipment Outlay',
            'account_class' => 'Expenses',
            'full_description' => '5-06-04-050 • Machinery and Equipment Outlay',
            'is_active' => true,
        ]);

        $ppmp1 = Ppmp::create([
            'uuid' => (string) Str::uuid(),
            'tracking_number' => 'PMOGOODS-2027-000001',
            'ppmp_number' => '1',
            'office_id' => $this->office->id,
            'implementing_unit' => 'Office of the Provincial Procurement Management Officer',
            'created_by' => $this->endUser->id,
            'title' => 'Supply and Delivery of Accountable Forms',
            'account_code' => '5-02-03-020',
            'account_code_id' => $mooeAccount->id,
            'source_of_fund' => 'CY 2027 LGDF - General Fund',
            'fiscal_year' => '2027',
            'plan_type' => 'INDICATIVE',
            'status' => 'READY_TO_PRINT',
            'total_budget' => 550000,
            'app_data' => [
                'fiscal_year' => '2027',
                'plan_version_type' => 'INDICATIVE',
                'rows' => [
                    [
                        'id' => 1,
                        'projectTitle' => "5-02-03-020\nSupply and Delivery of Official Receipts",
                        'endUser' => 'Office of the Provincial Procurement Management Officer',
                        'generalDescription' => 'Goods',
                        'modeOfProcurement' => 'Public Bidding',
                        'startDate' => 'Jan 2027',
                        'endDate' => 'Mar 2027',
                        'sourceOfFund' => 'General Fund',
                        'estimatedBudget' => 550000,
                        'procurementStrategy' => 'PMOGOODS-2027-000001To be consolidated',
                    ],
                ],
            ],
        ]);

        $ppmp2 = Ppmp::create([
            'uuid' => (string) Str::uuid(),
            'tracking_number' => 'PMOINFRA-2027-000002',
            'ppmp_number' => '2',
            'office_id' => $this->office->id,
            'implementing_unit' => 'Provincial Engineering Office',
            'created_by' => $this->endUser->id,
            'title' => '=CMD|\' /C calc\'!A0 Malicious Title',
            'account_code' => '5-06-04-050',
            'account_code_id' => $coAccount->id,
            'source_of_fund' => 'Trust Fund',
            'fiscal_year' => '2027',
            'plan_type' => 'INDICATIVE',
            'status' => 'READY_TO_PRINT',
            'total_budget' => 1200000,
            'app_data' => [
                'fiscal_year' => '2027',
                'plan_version_type' => 'INDICATIVE',
                'rows' => [
                    [
                        'id' => 2,
                        'projectTitle' => '=CMD|\' /C calc\'!A0 Heavy Equipment',
                        'endUser' => 'Provincial Engineering Office',
                        'generalDescription' => 'Infrastructure Projects',
                        'modeOfProcurement' => 'Small Value Procurement',
                        'startDate' => 'Feb 2027',
                        'endDate' => 'Apr 2027',
                        'sourceOfFund' => 'Trust Fund',
                        'estimatedBudget' => 1200000,
                        'procurementStrategy' => '+1+1 Attack Remark',
                    ],
                ],
            ],
        ]);

        // Row with non-numeric account name ("Flood Control System") & missing schedule dates
        $ppmp3 = Ppmp::create([
            'uuid' => (string) Str::uuid(),
            'tracking_number' => 'PMOINFRA-2027-000003',
            'ppmp_number' => '3',
            'office_id' => $this->office->id,
            'implementing_unit' => 'Provincial Engineering Office',
            'created_by' => $this->endUser->id,
            'title' => 'Riverbank Flood Control Rehabilitation',
            'account_code' => 'Flood Control System',
            'source_of_fund' => 'General Fund',
            'fiscal_year' => '2027',
            'plan_type' => 'INDICATIVE',
            'status' => 'READY_TO_PRINT',
            'total_budget' => 4500000,
            'app_data' => [
                'fiscal_year' => '2027',
                'plan_version_type' => 'INDICATIVE',
                'rows' => [
                    [
                        'id' => 3,
                        'projectTitle' => 'Riverbank Flood Control Rehabilitation',
                        'endUser' => 'Provincial Engineering Office',
                        'generalDescription' => 'Infrastructure Projects',
                        'modeOfProcurement' => 'Public Bidding',
                        'startDate' => '',
                        'endDate' => '',
                        'sourceOfFund' => 'General Fund',
                        'estimatedBudget' => 0,
                        'procurementStrategy' => '',
                    ],
                ],
            ],
        ]);

        // Test export as Admin
        $response = $this->actingAs($this->admin)->post('/api/admin/reports/export-app-excel', [
            'uuids' => [$ppmp1->uuid, $ppmp2->uuid, $ppmp3->uuid],
            'fiscal_year' => '2027',
            'ready_only' => true,
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Inspect exported .xlsx archive
        $binary = $response->getFile()->getContent();
        $tmpCheck = tempnam(sys_get_temp_dir(), 'app_xlsx_check_');
        file_put_contents($tmpCheck, $binary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpCheck) === true);

        // All 5 official sheets preserved!
        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('name="APP"', $workbookXml);
        $this->assertStringContainsString('name="how_to_fill_out-definitions"', $workbookXml);
        $this->assertStringContainsString('name="data_validation"', $workbookXml);
        $this->assertStringContainsString('name="Object Code"', $workbookXml);
        $this->assertStringContainsString('name="Funding Source"', $workbookXml);

        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        // Title updated with FY 2027
        $this->assertStringContainsString('Province of Davao Del Sur Indicative Annual Procurement Plan for FY 2027', $sheet1Xml);

        // Zero-value orange conditional formatting removed & K/L/M columns widened
        $this->assertStringNotContainsString('<formula>0</formula>', $sheet1Xml);
        $this->assertStringContainsString('min="11" max="11" width="18.5"', $sheet1Xml);
        $this->assertStringContainsString('min="12" max="12" width="18.5"', $sheet1Xml);
        $this->assertStringContainsString('min="13" max="13" width="18.5"', $sheet1Xml);

        // Row 5 MOOE data, clean white styles, separated glued remark, and SUM(L5:M5) with M5=0
        $this->assertStringContainsString('<c r="A5" s="67"', $sheet1Xml);
        $this->assertStringContainsString('<c r="B5" s="66"', $sheet1Xml);
        $this->assertStringContainsString('Supply and Delivery of Official Receipts', $sheet1Xml);
        $this->assertStringContainsString('5020302000', $sheet1Xml);
        $this->assertStringContainsString('Competitive Bidding (Public Bidding)', $sheet1Xml);
        $this->assertStringContainsString('Regular Agency Fund (01000000)', $sheet1Xml);
        $this->assertStringContainsString('<f>SUM(L5:M5)</f><v>550000</v>', $sheet1Xml);
        $this->assertStringContainsString('<c r="M5" s="71"><v>0</v></c>', $sheet1Xml);
        $this->assertStringContainsString("PMOGOODS-2027-000001\nTo be consolidated", $sheet1Xml);

        // Row 6 Capital Outlay data, L6=0, & formula injection neutralized with leading apostrophe
        $this->assertStringContainsString("'=CMD|' /C calc'!A0 Heavy Equipment", $sheet1Xml);
        $this->assertStringContainsString("PMOINFRA-2027-000002\n+1+1 Attack Remark", $sheet1Xml);
        $this->assertStringContainsString('Trust Receipts (07000000)', $sheet1Xml);
        $this->assertStringContainsString('<f>SUM(L6:M6)</f><v>1200000</v>', $sheet1Xml);
        $this->assertStringContainsString('<c r="L6" s="71"><v>0</v></c>', $sheet1Xml);

        // Row 7 non-numeric "Flood Control System" resolves to a 10-digit UACS code, budget falls back to total_budget (4,500,000), and all A..N cells are populated
        $dom = new \DOMDocument();
        $dom->loadXML($sheet1Xml);
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        foreach ([5, 6, 7] as $rowNum) {
            foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $col) {
                $cell = $xp->query("//s:sheetData/s:row[@r='{$rowNum}']/s:c[@r='{$col}{$rowNum}']")->item(0);
                $this->assertNotNull($cell, "Cell {$col}{$rowNum} must exist");
                $this->assertNotSame('', trim($cell->textContent), "Cell {$col}{$rowNum} must not be blank");
            }
        }

        $c7 = $xp->query("//s:sheetData/s:row[@r='7']/s:c[@r='C7']")->item(0);
        $this->assertMatchesRegularExpression('/^\d{10}$/', trim((string) $c7?->textContent));
        $this->assertStringContainsString('<f>SUM(L7:M7)</f><v>4500000</v>', $sheet1Xml);

        $zip->close();
        @unlink($tmpCheck);

        // Super Admin also authorized
        $this->actingAs($this->superAdmin)->post('/api/admin/reports/export-app-excel', [
            'uuids' => [$ppmp1->uuid],
        ], ['Accept' => 'application/json'])->assertOk();
    }
}
