<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use craft\db\Migration;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\migrations\Install;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Both install migrations: the Yii one for Craft 4 and 5, the Laravel one for Craft 6.
 *
 * A site upgraded from Craft 5 to 6 keeps the tables the classic migration made, while a
 * fresh Craft 6 install gets the native ones. So the two must agree on every column's type
 * and nullability, not only on its name (which DualLayerTest already checks).
 */
class InstallMigrationTest extends TestCase
{

    /** @var string Classic migration, comments stripped. */
    private string $classic;

    /** @var string Native migration, comments stripped. */
    private string $native;

    protected function setUp(): void
    {
        $this->classic = Source::code('src/migrations/Install.php');
        $this->native = Source::code('database/migrations/Install.php');
    }

    /**
     * Each column of one table in the classic migration, as name => definition.
     */
    private function classicColumns(string $tableVariable): array
    {
        // Get the createTable() call for the table
        $this->assertSame(1, preg_match('/createTable\(\$'.$tableVariable.', \[(.*?)\n\s*\]\);/s', $this->classic, $match), $tableVariable);

        // Get each column
        preg_match_all("/'(\w+)'\s*=>\s*(\\\$this->[^\n]+),$/m", $match[1], $columns, PREG_SET_ORDER);

        // Return them, by name
        return array_column($columns, 2, 1);
    }

    /**
     * Each column of one table in the native migration, as name => definition.
     */
    private function nativeColumns(string $table): array
    {
        // Get the Schema::create() call for the table
        $this->assertSame(1, preg_match('/Schema::create\(Store::'.$table.', function \(Blueprint \$table\) \{(.*?)\n\s*\}\);/s', $this->native, $match), $table);

        // Initialize the columns
        $columns = [];

        // An auto-incrementing key
        if (str_contains($match[1], '$table->id();')) {
            $columns['id'] = '$table->id()';
        }

        // Every other column
        preg_match_all("/\\\$table->(?!index|foreign)(\w+)\('(\w+)'([^\n]*);/", $match[1], $found, PREG_SET_ORDER);
        foreach ($found as $column) {
            $columns[$column[2]] = "\$table->{$column[1]}('{$column[2]}'{$column[3]}";
        }

        // Return them
        return $columns;
    }

    /**
     * Reduce a column definition from either migration to a comparable type.
     */
    private function type(string $definition): string
    {
        // Keyed on what each migration can say
        $patterns = [
            '/\$this->primaryKey\(\)|\$table->id\(\)/' => 'autoincrement',
            "/\\\$this->uid\(\)|\\\$table->char\('uid', 36\)/" => 'uid',
            '/\$this->integer\(\)|\$table->integer\(/' => 'integer',
            '/\$this->smallInteger\(\)|\$table->smallInteger\(/' => 'smallInteger',
            '/\$this->boolean\(\)|\$table->boolean\(/' => 'boolean',
            '/\$this->mediumText\(\)|\$table->mediumText\(/' => 'mediumText',
            '/\$this->text\(\)|\$table->text\(/' => 'text',
            '/\$this->dateTime\(\)|\$table->dateTime\(/' => 'dateTime',
        ];

        foreach ($patterns as $pattern => $type) {
            if (preg_match($pattern, $definition)) {
                return $type;
            }
        }

        // Strings carry a length: string(20) or string('x', 20), else the default 255
        if (preg_match("/\\\$this->string\((\d*)\)|\\\$table->string\('\w+'(?:, (\d+))?\)/", $definition, $match)) {
            return 'string('.((($match[1] ?? '') ?: ($match[2] ?? '')) ?: '255').')';
        }

        // Unknown, so the comparison fails loudly
        return "unknown: {$definition}";
    }

    /**
     * Whether a column definition from either migration allows null.
     */
    private function nullable(string $definition): bool
    {
        // Classic columns are nullable unless told otherwise
        if (str_starts_with($definition, '$this->')) {
            return !preg_match('/notNull\(\)|primaryKey\(\)|uid\(\)/', $definition);
        }

        // Native columns are not null unless told otherwise
        return str_contains($definition, '->nullable()');
    }

    // ========================================================================= //
    // Classes

    public function testTheClassicMigrationIsACraftMigration(): void
    {
        $this->assertTrue(is_subclass_of(Install::class, Migration::class));
    }

    public function testTheNativeMigrationIsAnAnonymousLaravelMigration(): void
    {
        $this->assertStringContainsString('return new class extends Migration', $this->native);
        $this->assertStringContainsString('use Illuminate\Database\Migrations\Migration;', $this->native);
    }

    public function testTheTableNames(): void
    {
        // Renaming either orphans every existing install's data
        $this->assertSame('projectmonitor_projects', Store::PROJECTS);
        $this->assertSame('projectmonitor_pings', Store::PINGS);
    }

    // ========================================================================= //
    // Columns

    public function testTheClassicProjectsTable(): void
    {
        $this->assertSame([
            'id'             => '$this->integer()->notNull()',
            'projectUrl'     => '$this->string()->notNull()',
            'accessKey' => '$this->string()',
            'isSelf'         => '$this->boolean()->notNull()->defaultValue(false)',
            'dateCreated'    => '$this->dateTime()->notNull()',
            'dateUpdated'    => '$this->dateTime()->notNull()',
            'uid'            => '$this->uid()',
        ], $this->classicColumns('projects'));

        // The ID is the element's, so it's a plain key rather than an auto-increment
        $this->assertStringContainsString("'PRIMARY KEY([[id]])',", $this->classic);
    }

    public function testTheNativeProjectsKeyIsTheElementsId(): void
    {
        $this->assertStringContainsString("\$table->integer('id')->primary();", $this->native);
    }

    public static function tables(): array
    {
        return [
            'projects' => ['projects', 'PROJECTS'],
            'pings' => ['pings', 'PINGS'],
        ];
    }

    #[DataProvider('tables')]
    public function testBothMigrationsGiveEachColumnTheSameType(string $classicTable, string $nativeTable): void
    {
        $classic = array_map(fn($d) => $this->type($d), $this->classicColumns($classicTable));
        $native = array_map(fn($d) => $this->type($d), $this->nativeColumns($nativeTable));

        $this->assertNotEmpty($classic);
        $this->assertSame($classic, $native);
    }

    #[DataProvider('tables')]
    public function testBothMigrationsGiveEachColumnTheSameNullability(string $classicTable, string $nativeTable): void
    {
        $classic = array_map(fn($d) => $this->nullable($d), $this->classicColumns($classicTable));
        $native = array_map(fn($d) => $this->nullable($d), $this->nativeColumns($nativeTable));

        $this->assertNotEmpty($classic);
        $this->assertSame($classic, $native);
    }

    public function testThePingsTableKeepsTheReportFields(): void
    {
        // Each column holds one field of the health report the monitor stores
        $this->assertSame([
            'id', 'projectId', 'status', 'httpStatus', 'errorCode', 'errorDetail', 'reportSchema',
            'pluginVersion', 'craftVersion', 'craftEdition', 'phpVersion', 'dbDriver', 'dbVersion',
            'pluginCount', 'updatesAvailable', 'criticalUpdate', 'queuePending', 'queueFailed',
            'payload', 'dateRequested', 'dateCompleted', 'dateCreated', 'dateUpdated', 'uid',
        ], array_keys($this->classicColumns('pings')));
    }

    public function testTheTypeReducerKnowsEveryColumn(): void
    {
        // Proves the parity checks above never compare two "unknown" values
        foreach (['projects' => 'PROJECTS', 'pings' => 'PINGS'] as $classic => $native) {
            foreach (array_merge($this->classicColumns($classic), $this->nativeColumns($native)) as $definition) {
                $this->assertStringStartsNotWith('unknown', $this->type($definition), $definition);
            }
        }
    }

    // ========================================================================= //
    // Keys and indexes

    public function testBothMigrationsDeleteAProjectRowWithItsElement(): void
    {
        $this->assertStringContainsString("\$this->addForeignKey(null, \$projects, ['id'], Table::ELEMENTS, ['id'], 'CASCADE');", $this->classic);
        $this->assertStringContainsString("\$table->foreign('id')->references('id')->on(Table::ELEMENTS)->cascadeOnDelete();", $this->native);
    }

    public function testBothMigrationsDeletePingsWithTheirProject(): void
    {
        $this->assertStringContainsString("\$this->addForeignKey(null, \$pings, ['projectId'], \$projects, ['id'], 'CASCADE');", $this->classic);
        $this->assertStringContainsString("\$table->foreign('projectId')->references('id')->on(Store::PROJECTS)->cascadeOnDelete();", $this->native);
    }

    public function testBothMigrationsIndexThePingsOfEachProject(): void
    {
        $this->assertStringContainsString("\$this->createIndex(null, \$pings, ['projectId', 'status']);", $this->classic);
        $this->assertStringContainsString("\$table->index(['projectId', 'status']);", $this->native);
    }

    public function testBothMigrationsCreateTheProjectsTableFirst(): void
    {
        // The pings table's foreign key points at it
        foreach (['classic' => [$this->classic, 'createTable($projects', 'createTable($pings'], 'native' => [$this->native, 'Schema::create(Store::PROJECTS', 'Schema::create(Store::PINGS']] as $layer => [$code, $first, $second]) {
            $this->assertNotFalse(strpos($code, $first), $layer);
            $this->assertNotFalse(strpos($code, $second), $layer);
            $this->assertLessThan(strpos($code, $second), strpos($code, $first), $layer);
        }
    }

    // ========================================================================= //
    // Reinstalling

    public function testBothMigrationsSkipWhatAlreadyExists(): void
    {
        // A half-finished install can be run again
        $this->assertStringContainsString('if (!$this->db->tableExists($projects))', $this->classic);
        $this->assertStringContainsString('if (!$this->db->tableExists($pings))', $this->classic);
        $this->assertStringContainsString('if (!Craft::$app->getStructures()->getStructureByUid(Store::STRUCTURE_UID))', $this->classic);

        $this->assertStringContainsString('if (!Schema::hasTable(Store::PROJECTS))', $this->native);
        $this->assertStringContainsString('if (!Schema::hasTable(Store::PINGS))', $this->native);
        $this->assertStringContainsString('if (!Structures::getStructureByUid(Store::STRUCTURE_UID))', $this->native);
    }

    // ========================================================================= //
    // Uninstalling

    public function testBothMigrationsDeleteTheProjectElements(): void
    {
        // Otherwise the elements table keeps rows of a type nothing can load
        $this->assertStringContainsString('$this->delete(Table::ELEMENTS, [\'type\' => Project::class]);', Source::method($this->classic, 'safeDown'));
        $this->assertStringContainsString("DB::table(Table::ELEMENTS)->where('type', Project::class)->delete();", Source::method($this->native, 'down'));
    }

    public function testBothMigrationsDeleteTheStructure(): void
    {
        $this->assertStringContainsString('Craft::$app->getStructures()->deleteStructureById($structure->id);', Source::method($this->classic, 'safeDown'));
        $this->assertStringContainsString('Structures::deleteStructureById($structure->id);', Source::method($this->native, 'down'));
    }

    public function testBothMigrationsDropThePingsTableFirst(): void
    {
        // Its foreign key points at the projects table
        foreach (['classic' => [Source::method($this->classic, 'safeDown'), "dropTableIfExists('{{%'.Store::PINGS.'}}')", "dropTableIfExists('{{%'.Store::PROJECTS.'}}')"], 'native' => [Source::method($this->native, 'down'), 'Schema::dropIfExists(Store::PINGS);', 'Schema::dropIfExists(Store::PROJECTS);']] as $layer => [$code, $first, $second]) {
            $this->assertNotFalse(strpos($code, $first), $layer);
            $this->assertNotFalse(strpos($code, $second), $layer);
            $this->assertLessThan(strpos($code, $second), strpos($code, $first), $layer);
        }
    }

    public function testEachLayerHasTheSameMigrations(): void
    {
        // Every new migration needs a schema version bump on both plugin classes
        $this->assertSame(['Install.php', 'm261204_000000_rename_to_access_key.php'], array_values(array_diff(scandir(Source::root().'/src/migrations'), ['.', '..'])));
        $this->assertSame(['2026_12_04_000000_rename_to_access_key.php', 'Install.php'], array_values(array_diff(scandir(Source::root().'/database/migrations'), ['.', '..'])));
    }

}
