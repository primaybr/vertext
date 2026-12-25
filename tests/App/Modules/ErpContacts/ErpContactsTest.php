<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpContacts;

use App\CMS\Csv;
use App\CMS\Hooks;
use App\CMS\ModuleLoader;
use App\CMS\Trash;
use App\Models\SettingModel;
use App\Modules\ErpContacts\Activities;
use App\Modules\ErpContacts\Addresses;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpContacts\Import;
use App\Modules\ErpContacts\Leads;
use App\Modules\ErpContacts\Module;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ErpContactsTest extends DatabaseTestCase
{
    private const CUSTOMER = ['name' => 'PT Maju', 'is_customer' => 1];

    /** @var list<array> */
    private array $announced = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->db();
        (new CoreModule())->install($db); // may be missing after another test class
        (new Module())->uninstall($db);
        (new CoreModule())->uninstall($db);
        (new CoreModule())->install($db);
        (new Module())->install($db);
        (new Model('settings'))->clearAllCache();
        Company::forget();
        Hooks::reset();
        $this->announced = [];
        Hooks::listen('erp.contact.created', function (array $payload): void {
            $this->announced[] = $payload;
        });
    }

    protected function tearDown(): void
    {
        Hooks::reset();
        ModuleLoader::refresh();
        Company::forget();
        parent::tearDown();
    }

    // -- Contacts ----------------------------------------------------------------

    public function testContactsAreNumberedAndTidied(): void
    {
        $first  = $this->contact($this->save(self::CUSTOMER + ['email' => 'Info@Maju.CO.ID', 'website' => 'maju.co.id', 'country' => 'id']));
        $second = $this->contact($this->save(['name' => 'CV Jaya', 'is_supplier' => 1]));

        $this->assertSame(['C00001', 'C00002'], [$first['code'], $second['code']]);
        $this->assertSame(['info@maju.co.id', 'https://maju.co.id', 'ID'], [$first['email'], $first['website'], $first['country']]);
        $this->assertNull($first['credit_limit']);
    }

    public function testWrongDetailsAreRefusedAndUseUpNoNumber(): void
    {
        foreach ([
            'name is required' => ['name' => ''], 'at most 200' => ['name' => str_repeat('x', 201)], 'Choose company' => ['kind' => 'robot'],
            'Choose customer' => ['is_customer' => 0], 'not a valid email' => ['email' => 'x@'], 'valid web address' => ['website' => 'javascript://x.y/%0aalert(1)'],
            'not a valid web' => ['website' => 'javascript:alert(1)'], 'two-letter' => ['country' => 'I1'], '0 to 365' => ['payment_terms_days' => 366], 'cannot be negative' => ['credit_limit' => '-1'],
            'NPWP' => ['country' => 'ID', 'tax_number' => '123'],
        ] as $message => $wrong) {
            $this->assertRefused($message, static fn(Connection $db) => Contacts::save($db, null, $wrong + self::CUSTOMER));
        }
        $this->assertSame('C00001', $this->contact($this->save(self::CUSTOMER))['code']);
    }

    public function testBecomingACustomerEndsTheLead(): void
    {
        $id = $this->save(['name' => 'Budi', 'is_lead' => 1, 'phone' => '0812']);
        Tx::run(static fn(Connection $db) => Contacts::save($db, $id, ['is_customer' => 1]));

        $contact = $this->contact($id);
        $this->assertSame([true, false, '0812'], [(bool) $contact['is_customer'], (bool) $contact['is_lead'], $contact['phone']]);
    }

    public function testSearchTakesWildcardsLiterally(): void
    {
        $this->save(self::CUSTOMER);
        $this->save(['name' => '100% Kopi', 'is_supplier' => 1]);

        $this->assertSame(1, (int) Contacts::query('', '%')->totalRows());
        $this->assertSame(1, (int) Contacts::query('customer', 'maju')->totalRows());
        $this->assertSame(0, (int) Contacts::query('supplier', 'maju')->totalRows());
    }

    public function testSameEmailOrTaxNumberIsPointedOut(): void
    {
        $this->save(self::CUSTOMER + ['email' => 'a@b.co']);
        $twin = $this->save(['name' => 'Other', 'is_supplier' => 1, 'email' => 'A@b.co']);
        $lone = $this->save(['name' => 'Lone', 'is_supplier' => 1]);

        $this->assertSame('C00001', Contacts::twin($this->db(), $twin)['code']);
        $this->assertNull(Contacts::twin($this->db(), $lone));
    }

    // -- Addresses and activities ------------------------------------------------

    public function testOneAddressIsAlwaysTheDefault(): void
    {
        $id   = $this->save(self::CUSTOMER);
        $save = static fn(array $data, ?string $address = null) => Tx::run(static fn(Connection $db) => Addresses::save($db, $id, $address, $data));
        $save(['address' => 'First']);
        $save(['address' => 'Second', 'is_shipping' => 1]);
        $this->assertSame(['First' => [true, false], 'Second' => [false, true]], $this->defaults($id));

        $second = (new Model('erp_contact_addresses'))->where('address', 'Second')->get(1)['id'];
        Tx::run(static fn(Connection $db) => Addresses::delete($db, $id, $second));
        $this->assertSame(['First' => [true, true]], $this->defaults($id));

        $this->assertRefused('address is required', static fn(Connection $db) => Addresses::save($db, $id, null, ['address' => ' ']));
        $other = $this->save(['name' => 'Other', 'is_supplier' => 1]);
        $first = (new Model('erp_contact_addresses'))->get(1)['id'];
        $this->assertRefused('no longer exists', static fn(Connection $db) => Addresses::save($db, $other, $first, ['address' => 'Stolen']));
    }

    public function testActivitiesStayOpenUntilDone(): void
    {
        $user = $this->seedAdminUser('erp-contacts-test@example.com');
        $id   = $this->save(self::CUSTOMER);
        $save = static fn(array $data) => Tx::run(static fn(Connection $db) => Activities::save($db, $id, null, $data + ['type' => 'call', 'details' => '', 'due_on' => null, 'assigned_to' => null]));
        $save(['subject' => 'Later', 'due_on' => '2026-12-31', 'assigned_to' => $user]);
        $save(['subject' => 'Sooner', 'due_on' => '2026-12-01']);
        $save(['subject' => 'Just a note']);

        $this->assertSame(['Sooner', 'Later'], array_column(Activities::open()->orderBy('erp_contact_activities.due_on', 'ASC')->get(), 'subject'));
        $mine = Activities::open($user)->get();
        $this->assertSame(['Later'], array_column($mine, 'subject'));

        Tx::run(static fn(Connection $db) => Activities::setDone($db, $id, $mine[0]['id'], true));
        $this->assertSame(0, (int) Activities::open($user)->totalRows());
        Tx::run(static fn(Connection $db) => Activities::setDone($db, $id, $mine[0]['id'], false));
        $this->assertSame(1, (int) Activities::open($user)->totalRows());

        $wrong = ['type' => 'call', 'subject' => 'x', 'details' => '', 'due_on' => null, 'assigned_to' => null];
        foreach (['kind of activity' => ['type' => 'fax'], 'subject is required' => ['subject' => ''], 'date' => ['due_on' => '2026-02-30'], 'active user' => ['assigned_to' => $id]] as $message => $change) {
            $this->assertRefused($message, static fn(Connection $db) => Activities::save($db, $id, null, $change + $wrong));
        }
    }

    // -- Leads -------------------------------------------------------------------

    public function testMessagesOnlyBecomeLeadsFromChosenForms(): void
    {
        $contact = ['name' => 'Budi', 'email' => 'Budi@Example.com', 'subject' => '', 'message' => 'Hello'];
        Leads::fromContactForm($contact);
        Leads::fromForm($this->submission());
        $this->assertSame(0, (int) Contacts::query()->totalRows());

        (new SettingModel())->setValue(Leads::SETTING, ['contact' => true, 'forms' => ['f1']]);
        Leads::fromContactForm($contact);
        Leads::fromContactForm(['message' => 'Again', 'email' => 'budi@example.com'] + $contact);
        $lead = Contacts::query('lead')->get(1);
        $this->assertSame(['Budi', 'person', 'contact'], [$lead['name'], $lead['kind'], $lead['source']]);
        $this->assertSame(1, (int) Contacts::query()->totalRows());
        $this->assertSame(2, (int) (new Model('erp_contact_activities'))->where('contact_id', $lead['id'])->totalRows());
        $this->assertSame([[$lead['id'], ['lead']]], array_map(static fn(array $a): array => [$a['id'], $a['roles']], $this->announced));
    }

    public function testFormFieldsAreRecognisedByTypeAndLabel(): void
    {
        (new SettingModel())->setValue(Leads::SETTING, ['contact' => false, 'forms' => ['f1']]);
        Leads::fromForm($this->submission());

        $lead = Contacts::query('lead')->get(1);
        $this->assertSame(['PT Kopi', 'company', 'Siti', 'siti@kopi.id', '+62 812'], [$lead['name'], $lead['kind'], $lead['contact_person'], $lead['email'], $lead['phone']]);
        $this->assertStringContainsString('Interest: Beans, Milk', (new Model('erp_contact_activities'))->get(1)['details']);

        // Without a way to answer there is no lead
        Leads::fromForm(['data' => ['n' => 'Nobody', 'e' => 'not an address']] + $this->submission());
        $this->assertSame(1, (int) Contacts::query()->totalRows());
    }

    public function testTwoMessagesAtTheSameMomentMakeOneLead(): void
    {
        (new SettingModel())->setValue(Leads::SETTING, ['contact' => true, 'forms' => []]);
        $code = 'require $argv[1]; App\Modules\ErpContacts\Leads::fromContactForm(["name" => "Budi", "email" => "budi@example.com", "subject" => "Hi", "message" => "x"]);';
        $processes = $pipes = [];
        for ($i = 0; $i < 3; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }
        foreach ($processes as $i => $process) {
            $output = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $output);
        }
        $this->assertSame(1, (int) Contacts::query()->totalRows());
        $this->assertSame(3, (int) (new Model('erp_contact_activities'))->totalRows());
    }

    // -- Import ------------------------------------------------------------------

    public function testAnExcelFileInIndonesianStyleIsRead(): void
    {
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        Company::forget();
        $csv = "\xEF\xBB\xBFName;Contact Person;Phone;Roles;Credit Limit;Address;Unknown\r\n"
            . "PT Kopi;Ren\u{e9};'+62 812;customer supplier;1.500.000,50;\"Jl. Satu\nLantai 2\";x\r\n;;;;;;\r\nCV Teh;;;;;;\r\n";
        $this->assertSame(['added' => 2, 'skipped' => 0], $this->import($csv));

        $kopi = Contacts::query('', 'Kopi')->get(1);
        $this->assertSame(["Ren\u{e9}", '+62 812', '1500000.5000', true, true], [$kopi['contact_person'], $kopi['phone'], $kopi['credit_limit'], (bool) $kopi['is_customer'], (bool) $kopi['is_supplier']]);
        $this->assertSame("Jl. Satu\nLantai 2", (new Model('erp_contact_addresses'))->where('contact_id', $kopi['id'])->get(1)['address']);
        $this->assertSame(1, (int) Contacts::query('lead', 'Teh')->totalRows());

        $this->assertSame(['added' => 1, 'skipped' => 0], $this->import("name\nCaf\xE9\n")); // Windows-1252
        $this->assertSame(1, (int) Contacts::query('', "Caf\u{e9}")->totalRows());
    }

    public function testKnownContactsAreSkippedAlsoWithinTheFile(): void
    {
        $this->save(self::CUSTOMER + ['email' => 'a@b.co']);
        $csv = "name,email\nRenamed,A@B.co\npt maju,\nNew,n@b.co\nNew again,N@b.co\nPT Maju,other@b.co\n";
        $this->assertSame(['added' => 2, 'skipped' => 3], $this->import($csv));
        $this->assertSame(['added' => 0, 'skipped' => 5], $this->import($csv));
    }

    public function testOneWrongRowImportsNothing(): void
    {
        $this->assertRefused('Row 3: "x@" is not a valid', static fn(Connection $db) => Import::run($db, "name,email\nGood,g@b.co\nBad,x@\n", 'lead'));
        $this->assertRefused('"boss" is not a role', static fn(Connection $db) => Import::run($db, "name,roles\nA,boss\n", 'lead'));
        $this->assertRefused('number of days', static fn(Connection $db) => Import::run($db, "name,payment_terms_days\nA,soon\n", 'lead'));
        $this->assertRefused('one of them has to be "name"', static fn(Connection $db) => Import::run($db, "a,b\n1,2\n", 'lead'));
        $this->assertRefused('no contacts', static fn(Connection $db) => Import::run($db, "name\n", 'lead'));
        $this->assertRefused('at most 2000', static fn(Connection $db) => Import::run($db, "name\n" . implode("\n", range(1, 2001)), 'lead'));
        $this->assertSame(0, (int) Contacts::query()->totalRows());
    }

    public function testExportedTextComesBackUnchanged(): void
    {
        $row    = ['name' => '=Formula "Co", Ltd', 'phone' => '+62 812', 'notes' => "- one\n- two"];
        $stream = fopen('php://temp', 'r+');
        Csv::put($stream, array_keys($row));
        Csv::put($stream, array_values($row));
        rewind($stream);
        $this->import((string) stream_get_contents($stream));

        $this->assertSame($row, array_intersect_key(Contacts::query()->get(1), $row));
    }

    // -- Life cycle --------------------------------------------------------------

    public function testTrashAndPurge(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/App/Modules/ErpContacts/module.json'), true);
        FixtureModule::set(['erp-contacts' => $manifest], ['erp-contacts' => 'ErpContacts']);
        $type = Trash::types()['erp_contacts'];
        $id   = $this->save(self::CUSTOMER);
        Tx::run(static fn(Connection $db) => Addresses::save($db, $id, null, ['address' => 'First']));
        $trash = static fn() => (new Model('erp_contacts'))->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);

        $trash();
        $this->assertRefused('no longer exists', static fn(Connection $db) => Contacts::save($db, $id, ['name' => 'x']));
        $this->assertNotNull(Trash::restore($type, $id));
        $this->assertSame('C00001', $this->contact($id)['code']);
        $trash();
        $this->assertTrue(Trash::purge($type, $id));
        $this->assertSame(0, (int) (new Model('erp_contact_addresses'))->totalRows());
        $this->assertSame('C00002', $this->contact($this->save(self::CUSTOMER))['code'], 'A number is never given out twice');
    }

    public function testUninstallLeavesNothingBehind(): void
    {
        $this->save(self::CUSTOMER);
        (new Module())->uninstall($this->db());

        $this->assertSame(0, (int) (new Model('erp_sequences'))->where('code', Contacts::SEQUENCE)->totalRows());
        $this->assertSame(0, (int) (new Model('permissions'))->where('module', 'erp-contacts')->totalRows());
        $this->assertSame(0, (int) (new Model('settings'))->where('key', Leads::SETTING)->totalRows());
        (new Module())->install($this->db());
        $this->assertSame('C00001', $this->contact($this->save(self::CUSTOMER))['code']);
    }

    // -- Helpers -----------------------------------------------------------------

    private function submission(): array
    {
        return [
            'form_id' => 'f1', 'form_name' => 'Order', 'submission_id' => 's1',
            'data'    => ['n' => 'Siti', 'e' => 'Siti@Kopi.id', 'c' => 'PT Kopi', 'p' => '+62 812', 'i' => ['Beans', 'Milk']],
            'fields'  => [
                ['id' => 'c', 'type' => 'text', 'label' => 'Nama Perusahaan'], ['id' => 'n', 'type' => 'text', 'label' => 'Nama'],
                ['id' => 'e', 'type' => 'email', 'label' => 'Reply to'], ['id' => 'p', 'type' => 'text', 'label' => 'No. HP'],
                ['id' => 'i', 'type' => 'checkbox', 'label' => 'Interest'],
            ],
        ];
    }

    private function save(array $data): string
    {
        return Tx::run(static fn(Connection $db): string => Contacts::save($db, null, $data));
    }

    private function import(string $csv): array
    {
        return Tx::run(static fn(Connection $db): array => Import::run($db, $csv, 'lead'));
    }

    private function contact(string $id): array
    {
        return (new Model('erp_contacts'))->where('id', $id)->get(1);
    }

    /** @return array<string, array{bool, bool}> Address => used for invoices, used for deliveries */
    private function defaults(string $id): array
    {
        $rows = (new Model('erp_contact_addresses'))->where('contact_id', $id)->orderBy('address', 'ASC')->get();

        return array_combine(array_column($rows, 'address'), array_map(static fn(array $row): array => [(bool) $row['is_billing'], (bool) $row['is_shipping']], $rows));
    }

    private function assertRefused(string $message, callable $work): void
    {
        try {
            Tx::run($work);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail("Not refused: {$message}");
    }

    private function db(): Connection
    {
        // Kept, because a connection goes back to the pool together with its Model
        static $orm;

        return ($orm ??= new Model('settings'))->db;
    }
}
