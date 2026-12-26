<?php

declare(strict_types=1);

namespace Tests\App\Modules\Catalog;

use App\CMS\Auth;
use App\CMS\Hooks;
use App\CMS\Trash;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Import;
use App\Modules\Catalog\Module;
use App\Modules\Catalog\Products;
use App\Modules\Media\Module as MediaModule;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\FixtureModule;

/** Variants, category tree, images, details, import and export, and the event other modules listen to. */
final class CatalogFeaturesTest extends CatalogTestCase
{
    protected function tearDown(): void
    {
        Hooks::reset();
        parent::tearDown();
    }

    // -- Variants --------------------------------------------------------------------

    public function testVariantsAreOrdinaryProductsNamedByTheirGroup(): void
    {
        $clothes = $this->category('Clothes');
        $shirt   = $this->group('Shirt', ['Size' => ['S', 'M'], 'Colour' => ['Red', 'Blue']], ['category_id' => $clothes, 'brand' => 'Batik']);
        $this->assertCount(4, $this->missing($shirt));
        $added = Tx::run(fn(Connection $db): int => Groups::generate($db, $shirt, array_slice(Groups::missing($db, $this->groupRow($shirt)), 0, 3), ['unit_id' => $this->unit('PCS'), 'sales_price' => '50'], 'shirt'));

        $this->assertSame(3, $added);
        $variants = Groups::variants($this->db(), $this->groupRow($shirt));
        $this->assertSame(['SHIRT-S-RED', 'SHIRT-S-BLUE', 'SHIRT-M-RED'], array_column($variants, 'code'), 'in the order of the options');
        $this->assertSame(['Shirt - S / Red', 'Batik', $clothes, '50.0000'], [$variants[0]['name'], $variants[0]['brand'], $variants[0]['category_id'], $variants[0]['sales_price']]);
        $this->assertSame([['Size' => 'M', 'Colour' => 'Blue']], $this->missing($shirt));

        // A variant cannot leave the name, the options, or the combinations of its group
        $this->product('Other', ['brand' => 'X', 'sales_price' => '60'], $variants[0]['id']);
        $this->assertSame(['Shirt - S / Red', 'Batik', '60.0000'], array_map(fn(string $c) => $this->find($variants[0]['id'])[$c], ['name', 'brand', 'sales_price']));
        $this->assertRefused('already a variant "Shirt - S / Blue"', fn() => $this->product('x', ['option_values' => ['Size' => 'S', 'Colour' => 'Blue']], $variants[0]['id']));
        $this->assertRefused('Choose a value for "Size"', fn() => $this->product('x', ['option_values' => ['Size' => 'XXL', 'Colour' => 'Red']], $variants[0]['id']));
        $this->assertRefused('SHIRT-S-RED is already in use', fn(Connection $db) => Groups::generate($db, $shirt, [['Size' => 'S', 'Colour' => 'Red']], ['unit_id' => $this->unit('PCS')], 'SHIRT'));
        $this->assertSame([3, 3, 0], [Products::count($this->db()), Products::count($this->db(), '', 'batik'), Products::count($this->db(), 'single')]);
    }

    public function testAChangeOfTheGroupReachesItsVariants(): void
    {
        $shirt = $this->group('Shirt', ['Size' => ['S', 'M', 'L'], 'Colour' => ['Red']]);
        $this->generate($shirt, ['Size' => 'S', 'Colour' => 'Red'], ['Size' => 'M', 'Colour' => 'Red']);
        [$small, $medium] = array_column(Groups::variants($this->db(), $this->groupRow($shirt)), 'id');
        Tx::run(static fn(Connection $db) => Products::trash($db, $medium));

        // "Colour" gets another name, and both change places
        $this->group('T-shirt', ['Warna' => ['Red', 'Blue'], 'Size' => ['S', 'M']], ['brand' => 'New'], $shirt);
        $this->assertSame('T-shirt - Red / S', $this->find($small)['name']);
        $this->assertSame(['Warna' => 'Red', 'Size' => 'M'], Groups::values(['option_values' => $this->find($medium)['option_values'], 'group_options' => $this->groupRow($shirt)['options']]), 'in the trash too');
    }

    public function testRenamedOptionsAndValuesInUse(): void
    {
        $shirt = $this->group('Shirt', ['Size' => ['S', 'M', 'L'], 'Colour' => ['Red']]);
        $this->generate($shirt, ['Size' => 'S', 'Colour' => 'Red'], ['Size' => 'M', 'Colour' => 'Red']);
        [$small, $medium] = array_column(Groups::variants($this->db(), $this->groupRow($shirt)), 'id');
        Tx::run(static fn(Connection $db) => Products::trash($db, $medium));

        $this->group('T-shirt', ['Size' => ['S', 'M'], 'Warna' => ['Red', 'Blue']], ['brand' => 'New'], $shirt);
        $this->assertSame(['T-shirt - S / Red', 'New'], [$this->find($small)['name'], $this->find($small)['brand']]);
        $this->assertSame(['Size' => 'S', 'Warna' => 'Red'], Groups::values(Products::find($this->db(), $small)));

        $this->assertRefused('"T-shirt - S / Red" no longer fits', fn() => $this->group('T-shirt', ['Size' => ['M'], 'Warna' => ['Red']], [], $shirt));
        $this->assertRefused('in the trash no longer fits', fn() => $this->group('T-shirt', ['Size' => ['S'], 'Warna' => ['Red']], [], $shirt));
        $this->assertRefused('no longer fits', fn() => $this->group('T-shirt', ['Size' => ['S', 'M'], 'Warna' => ['Red'], 'Fit' => ['Slim']], [], $shirt));

        // Restored later, it has the name of today
        Trash::restore(Trash::types()['erp_products'], $medium);
        $this->assertSame(['T-shirt - M / Red', 'New'], [$this->find($medium)['name'], $this->find($medium)['brand']]);
        Tx::run(static fn(Connection $db) => Products::trash($db, $medium));
        $this->generate($shirt, ['Size' => 'M', 'Warna' => 'Red']);
        try {
            Trash::restore(Trash::types()['erp_products'], $medium);
            $this->fail('restored next to its twin');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('taken its place', $e->getMessage());
        }
    }

    public function testOptionsThatMakeNoSenseAreRefused(): void
    {
        foreach ([
            'one to 3 options' => [], 'values of "Size"' => ['Size' => []], 'same value twice' => ['Size' => ['M', 'm']], 'same name' => ['Size' => ['M'], 'size' => ['L']],
            'without ":"' => ['Size' => ['a;b']], 'at most 30' => ['Size' => [str_repeat('x', 31)]], 'too many' => ['A' => range('a', 'z'), 'B' => range('a', 'z'), 'C' => range('a', 'z')],
        ] as $message => $options) {
            $this->assertRefused($message, fn() => $this->group('Shirt', $options));
        }
        $this->group('Shirt', ['Size' => ['M']]);
        $this->assertRefused('already a product with variants', fn() => $this->group('SHIRT', ['Size' => ['M']]));
        $this->assertSame([['name' => 'Size', 'values' => ['S', '1,5 L', 'M']]], Groups::options([[' Size ', "S\r\n 1,5 L ;M\n\n"], ['', '']]));
        $numbers = $this->group('Shoe', ['Size' => ['10', '1e1', '010']]);
        $this->generate($numbers, ['Size' => '10']);
        $this->assertSame([['Size' => '1e1'], ['Size' => '010']], $this->missing($numbers), 'values are texts');
    }

    public function testAnExistingProductJoinsAndLeavesAGroup(): void
    {
        $shirt = $this->group('Shirt', ['Size' => ['S', 'M']], ['brand' => 'Batik']);
        $id    = $this->product('Old shirt', ['code' => 'OLD', 'sales_price' => '7']);
        $join  = static fn(Connection $db) => Groups::attach($db, $shirt, $id, ['Size' => 'M']);
        Tx::run($join);
        $this->assertSame(['OLD', 'Shirt - M', 'Batik'], [$this->find($id)['code'], $this->find($id)['name'], $this->find($id)['brand']]);
        $this->assertRefused('variant already', $join);
        $this->assertRefused('Choose a product', static fn(Connection $db) => Groups::attach($db, $shirt, 'junk', ['Size' => 'M']));

        Tx::run(static fn(Connection $db) => Groups::trash($db, $shirt));
        $this->assertSame([null, null, 'Shirt - M', '7.0000'], array_map(fn(string $c) => $this->find($id)[$c], ['group_id', 'option_values', 'name', 'sales_price']), 'it stays as a separate product');
        $this->assertSame(0, Groups::count($this->db()));
        Trash::restore(Trash::types()['catalog_product_groups'], $shirt);
        $this->assertSame(1, Groups::count($this->db(), 'batik'));
    }

    // -- Categories --------------------------------------------------------------------

    public function testCategoriesFormATree(): void
    {
        $clothes = $this->category('Clothes', ['position' => 2]);
        $food    = $this->category('Food', ['position' => 1]);
        $shirts  = $this->category('Shirts', ['parent_id' => $clothes]);
        $kids    = $this->category('Kids', ['parent_id' => $shirts]);
        $other   = $this->category('Kids', ['parent_id' => $food]);
        $this->product('Tiny shirt', ['category_id' => $kids]);

        $this->assertSame(['Food', 'Food > Kids', 'Clothes', 'Clothes > Shirts', 'Clothes > Shirts > Kids'], array_values(Categories::options($this->db())));
        $this->assertSame([0, 1, 0, 1, 2], array_column(Categories::tree($this->db()), 'depth'));
        $this->assertSame(['kids', 'kids-2'], [$this->categoryRow($kids)['slug'], $this->categoryRow($other)['slug']]);
        $this->assertSame([1, 1, 0], array_map(fn(string $id): int => Products::count($this->db(), '', '', $id), [$clothes, $kids, $food]), 'a category includes those inside it');

        $this->assertRefused('inside itself', fn() => $this->category('Clothes', ['parent_id' => $kids], $clothes));
        $this->assertRefused('inside itself', fn() => $this->category('Clothes', ['parent_id' => $clothes], $clothes));
        $this->assertRefused('already a category', fn() => $this->category('SHIRTS', ['parent_id' => $clothes]));
        $this->assertRefused('">"', fn() => $this->category('A > B'));
        $this->assertRefused('Choose a category', fn() => $this->category('X', ['parent_id' => 'junk']));
        foreach (['inside this one' => $shirts, 'products in this' => $kids] as $message => $id) {
            $this->assertRefused($message, static fn(Connection $db) => Categories::delete($db, $id));
        }
        Tx::run(static fn(Connection $db) => Categories::delete($db, $other));
        $this->category('Shirt', [], $shirts);
        $this->assertSame([$clothes, 'shirts'], [$this->categoryRow($shirts)['parent_id'], $this->categoryRow($shirts)['slug']], 'the rest stays');
    }

    // -- Details and images ----------------------------------------------------------------

    public function testDetailsAreCheckedAndStored(): void
    {
        $id = $this->product('Mug', ['weight' => '350.5', 'length' => '0', 'specifications' => Details::specifications("Material: Clay\n\n Note : a: b "), 'barcode' => '1']);
        $this->assertSame(['350.500', null, "Material: Clay\nNote: a: b"], [$this->find($id)['weight'], $this->find($id)['length'], Details::text($this->find($id)['specifications'])]);
        $this->assertRefused('Weight in grams', fn() => $this->product('X', ['weight' => '-1']));
        $this->assertRefused('Height in cm', fn() => $this->product('X', ['height' => '1000000']));
        $this->assertRefused('belongs to "Mug"', fn() => $this->product('X', ['barcode' => '1']));
        $this->product('Mug', ['barcode' => '1'], $id);
        $this->expectExceptionMessage('name and value');
        Details::specifications('Clay');
    }

    public function testImagesComeFromTheMediaLibrary(): void
    {
        $this->install(new MediaModule());
        FixtureModule::load('Catalog', 'Media');
        [$a, $b, $pdf] = [$this->file('a.jpg', 'Front'), $this->file('b.jpg'), $this->file('c.pdf', '', 'application/pdf')];
        $id = $this->product('Mug', ['images' => [$b, $a, $b, '']]);

        $pictures = Details::withPictures([$this->find($id)], '/site')[0]['pictures'];
        $this->assertSame([$b, $a], array_column($pictures, 'id'));
        $this->assertSame(['Front', '/site/uploads/media/a.jpg'], [$pictures[1]['alt'], $pictures[1]['url']]);
        $this->assertCount(1, Details::withPictures([$this->find($id)], '', true)[0]['pictures']);
        foreach ([[$pdf], ['junk'], ["{$a}' OR 1=1"]] as $images) {
            $this->assertRefused('from the media library', fn() => $this->product('X', ['images' => $images]));
        }

        (new Model('media_files'))->where('id', $a)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->assertSame([$b], array_column(Details::withPictures([$this->find($id)], '')[0]['pictures'], 'id'));
        $this->product('Mug', ['images' => [$a]], $id);
        FixtureModule::load('Catalog');
        $this->product('Cup', [], $id);
        $this->assertSame([[], [$a]], [Details::withPictures([$this->find($id)], '')[0]['pictures'], Details::decode($this->find($id)['images'])], 'kept while the media module is away');
        $category = fn(?string $image): string => $this->category('Mugs', ['image_id' => $image]);
        $this->assertRefused('from the media library', fn() => $category($b));
    }

    // -- Import and export --------------------------------------------------------------------

    public function testProductsGoOutAndComeBack(): void
    {
        $csv = "\xEF\xBB\xBFCode;Name;Group;Options;Unit;Category;Brand;Sales Price;Weight;Specifications;Is_active\n"
            . "tea-1;Tea;;;box;Food > Drinks;Sari;25000;100;\"Origin: Java\nGrade: A\";yes\n"
            . ";ignored;Shirt;Size: S; Colour: Red;;;;;;;\n" // options with ";" have to be quoted in such a file
            . "";
        $this->assertRefused('Row 3', static fn(Connection $db) => Import::run($db, $csv));
        $this->assertSame([0, []], [Products::count($this->db()), Categories::options($this->db())], 'all or nothing');

        $csv = str_replace("Shirt;Size: S; Colour: Red;;;;;;;", "Shirt;\"Size: S; Colour: Red\";pcs;Clothes;Batik;50000;;;\n;;shirt;\"Size: M; Colour: Red\";;;;60000;;;no", $csv);
        $this->assertSame(['added' => 3, 'updated' => 0], $this->import($csv));
        $tea = (new Model('erp_products'))->where('code', 'TEA-1')->get(1);
        $this->assertSame(['Tea', 'Sari', '25000.0000', '100.000', $this->unit('BOX')], array_map(static fn(string $c) => $tea[$c], ['name', 'brand', 'sales_price', 'weight', 'unit_id']));
        $this->assertSame(['Clothes', 'Food', 'Food > Drinks'], array_values(Categories::options($this->db())));
        $this->assertSame(['Shirt - M / Red', 'Shirt - S / Red', 'Tea'], array_column(Products::list($this->db()), 'name'));

        $before = $this->rows('SELECT * FROM erp_products ORDER BY code');
        $file   = $this->export();
        $this->assertStringContainsString('"Size: S; Colour: Red"', $file, 'in the order of the options');
        $this->assertSame(['added' => 0, 'updated' => 3], $this->import($file));
        $strip = static fn(array $rows): array => array_map(static fn(array $r): array => array_diff_key($r, ['updated_at' => 1]), $rows);
        $this->assertSame($strip($before), $strip($this->rows('SELECT * FROM erp_products ORDER BY code')), 'what goes out comes back the same');

        // Only what the file has changes, and an empty cell clears what is optional
        $this->assertSame(['added' => 0, 'updated' => 1], $this->import("code,name,brand,sales_price,weight\ntea-1,,,,\n"));
        $tea = (new Model('erp_products'))->where('code', 'TEA-1')->get(1);
        $this->assertSame(['Tea', '', '25000.0000', null, true], array_map(static fn(string $c) => $tea[$c], ['name', 'brand', 'sales_price', 'weight', 'is_active']));
        $this->assertSame(['added' => 1, 'updated' => 1], $this->import("name,group,options\n,Shirt,Size: L; Colour: Red\n,Shirt,Colour: Red; Size: M\n"), 'a new value, and a variant found by its options');
    }

    public function testMistakesInAFileAreNamedByRow(): void
    {
        $this->product('Tea', ['code' => 'TEA', 'barcode' => '9']);
        $gone = $this->product('Gone', ['code' => 'GONE']);
        Tx::run(static fn(Connection $db) => Products::trash($db, $gone));
        foreach ([
            'one of them has to be "name"' => "code\nA", 'has no products' => "name\n", 'Row 2: There is already a product "tea"' => "name\ntea", 'Row 3: There is already' => "name\nCup\nCup",
            'also in row 2' => "code,name\nA,X\na,Y", 'no unit "crate"' => "name,unit\nX,crate", 'use yes or no' => "name,is_active\nX,maybe", 'use goods or service' => "name,type\nX,thing",
            'not a valid number' => "name,sales_price\nX,abc", 'in the trash' => "code,name\nGONE,X", 'belongs to "Tea"' => "name,barcode\nX,9", 'Use letters' => "code,name\nA B,X",
            'needs its options' => "name,group\nX,Shirt", 'Choose a value for "Colour"' => "name,group,options\n,Shirt,Size: S; Colour: Red\n,Shirt,Size: M", 'name is required' => "code,name\nNEW,",
            'is not an option' => "name,group,options\n,Shirt,Size: S\n,Shirt,Size: M; Fit: Slim", 'See row 2' => "name,group,options\n,Shirt,Size: " . str_repeat('x', 40) . "\n,Shirt,Size: M", 'at most 200' => "name\n" . str_repeat('x', 201),
        ] as $message => $csv) {
            $this->assertRefused($message, static fn(Connection $db) => Import::run($db, $csv));
        }
        $this->assertSame([1, 0], [Products::count($this->db()), Groups::count($this->db())]);
    }

    public function testTheErpAddsItsColumnsToTheFile(): void
    {
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpInventory');
        $this->setUpCompany();
        $this->product('Tea', ['code' => 'TEA', 'purchase_price' => '1500']);
        $this->assertStringNotContainsString('purchase_price', $this->export(), 'only for people who may see it');
        $this->import("code,name,purchase_price\nTEA,Tea,9\n");
        $this->assertSame('1500.0000', $this->rows('SELECT purchase_price FROM erp_products')[0]['purchase_price']);

        $session = (new \ReflectionMethod(Auth::class, 'session'))->invoke(null);
        $session->set('admin_permissions', ['erp.inventory.products']);
        try {
            $this->assertRefused('no tax "VAT"', static fn(Connection $db) => Import::run($db, "code,name,sales_tax\nTEA,Tea,VAT"));
            $this->import("code,name,sales_tax,purchase_price,min_stock\nTEA,Tea,ppn,900,5\nCUP,Cup,,,\n");
            $tea = $this->rows("SELECT p.purchase_price, p.min_stock, t.code FROM erp_products p JOIN erp_taxes t ON t.id = p.sales_tax_id WHERE p.code = 'TEA'")[0];
            $this->assertSame(['900.0000', '5.0000', 'PPN'], array_values($tea));
            $this->assertNull($this->rows("SELECT purchase_price FROM erp_products WHERE code = 'CUP'")[0]['purchase_price'], 'still to complete');
            $file = $this->export();
            $this->assertStringContainsString('sales_tax,purchase_price,purchase_tax,min_stock', $file);
            $this->import($file);
            $this->assertSame($tea, $this->rows("SELECT p.purchase_price, p.min_stock, t.code FROM erp_products p JOIN erp_taxes t ON t.id = p.sales_tax_id WHERE p.code = 'TEA'")[0]);
        } finally {
            $session->set('admin_permissions', []);
        }
    }

    public function testAThousandProductsAtOnce(): void
    {
        $lines = ['code,name,category,sales_price,group,options'];
        for ($i = 1; $i <= 900; $i++) {
            $lines[] = "BULK-{$i},Product {$i},Shelf " . $i % 9 . ' > Box ' . $i % 27 . ",{$i},,";
        }
        for ($i = 1; $i <= 100; $i++) {
            $lines[] = "V-{$i},,Shoes,10,Shoe,Size: {$i}";
        }
        $start = microtime(true);
        $this->assertSame(['added' => 1000, 'updated' => 0], $this->import(implode("\n", $lines)));
        $this->assertLessThan(60, microtime(true) - $start);
        $this->assertSame([1000, 100], [Products::count($this->db()), Products::count($this->db(), '', 'V-') === 100 ? 100 : 0]);
        $this->assertSame(1001, substr_count($this->export(), "\n"));
    }

    // -- For other modules ------------------------------------------------------------------------

    public function testChangesAreAnnouncedOncePerActionAndOnlyWhenSaved(): void
    {
        $heard = [];
        Hooks::listen('catalog.product.changed', static function (array $payload) use (&$heard): void {
            $changes = array_map(static fn(array $p): string => "{$p['code']} {$p['action']}", $payload['products']);
            sort($changes);
            $heard[] = $changes;
        });
        $shirt = $this->group('Shirt', ['Size' => ['S', 'M']]);
        $this->generate($shirt, ['Size' => 'S'], ['Size' => 'M']);
        $this->group('Blouse', ['Size' => ['S', 'M']], [], $shirt);
        $id = $this->product('Tea');
        Tx::run(static function (Connection $db) use ($id): void {
            Products::save($db, $id, ['name' => 'Green tea']);
            Products::trash($db, $id);
        });
        $this->assertRefused('stop', function (Connection $db) use ($id): void {
            Products::save($db, null, ['name' => 'Never', 'unit_id' => $this->unit('PCS')]);
            throw new \DomainException('stop');
        });
        Trash::restore(Trash::types()['erp_products'], $id);

        $this->assertSame([['P00001 saved', 'P00002 saved'], ['P00001 saved', 'P00002 saved'], ['P00003 saved'], ['P00003 deleted'], ['P00003 saved']], $heard);
    }

    public function testAnUpdateFromTheFirstVersionAddsWhatIsNew(): void
    {
        $drinks = $this->category('Hot drinks');
        $tea    = $this->product('Tea', ['category_id' => $drinks]);
        $after  = $this->columns();
        $this->sql('ALTER TABLE erp_products DROP COLUMN brand, DROP COLUMN weight, DROP COLUMN length, DROP COLUMN width, DROP COLUMN height, DROP COLUMN specifications, DROP COLUMN images, DROP COLUMN group_id, DROP COLUMN option_values',
            'DROP TABLE catalog_product_groups', 'ALTER TABLE erp_product_categories DROP COLUMN parent_id, DROP COLUMN slug, DROP COLUMN image_id, DROP COLUMN position', 'ALTER TABLE erp_product_categories ADD UNIQUE (name)',
            "INSERT INTO erp_product_categories (name) VALUES ('Hot-Drinks'), ('...')");

        (new Module())->upgrade($this->db(), '0.0.1');
        (new Module())->upgrade($this->db(), '0.0.1');
        $this->assertSame($after, $this->columns());
        $this->assertEqualsCanonicalizing(['hot-drinks', 'hot-drinks-2', 'category'], array_column($this->rows('SELECT slug FROM erp_product_categories'), 'slug'));
        $this->assertSame($drinks, $this->find($tea)['category_id']);
        $this->category('Hot-Drinks', ['parent_id' => $drinks]);
    }

    // -- Helpers -------------------------------------------------------------------------------------

    /** @param array<string, list<string>> $options */
    private function group(string $name, array $options, array $data = [], ?string $id = null): string
    {
        $data += ['name' => $name, 'options' => array_map(static fn(string $n, array $v): array => ['name' => $n, 'values' => $v], array_keys($options), $options)];

        return Tx::run(static fn(Connection $db): string => Groups::save($db, $id, $data));
    }

    private function groupRow(string $id): array
    {
        return (new Model('catalog_product_groups'))->where('id', $id)->get(1);
    }

    private function generate(string $group, array ...$combinations): void
    {
        Tx::run(fn(Connection $db): int => Groups::generate($db, $group, $combinations, ['unit_id' => $this->unit('PCS')]));
    }

    private function missing(string $group): array
    {
        return Groups::missing($this->db(), $this->groupRow($group));
    }

    private function category(string $name, array $data = [], ?string $id = null): string
    {
        return Tx::run(static fn(Connection $db): string => Categories::save($db, $id, ['name' => $name] + $data));
    }

    private function categoryRow(string $id): array
    {
        return (new Model('erp_product_categories'))->where('id', $id)->get(1);
    }

    private function file(string $name, string $alt = '', string $type = 'image/jpeg'): string
    {
        return (string) (new Model('media_files'))->save(['filename' => $name, 'original_name' => $name, 'mime_type' => $type, 'size' => 1, 'alt_text' => $alt]);
    }

    private function import(string $csv): array
    {
        return Tx::run(static fn(Connection $db): array => Import::run($db, $csv));
    }

    private function export(): string
    {
        $out = fopen('php://temp', 'r+');
        foreach (Import::export($this->db()) as $row) {
            \App\CMS\Csv::put($out, $row);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
