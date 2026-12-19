<?php

/**
 * Tests query builder SQL without executing the queries.
 *
 * @package    Kohana/Database
 * @group      kohana
 * @group      kohana.database
 * @category   Test
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
class Kohana_Database_Query_BuilderTest extends Unittest_TestCase {
	protected function database_config($prefix = '')
	{
		return [
			'type' => 'PDO',
			'connection' => ['dsn' => 'sqlite::memory:'],
			'table_prefix' => $prefix,
			'identifier' => '"',
		];
	}

	public function test_update_reset_clears_order_by()
	{
		$db = new Database_PDO('unittest_builder', $this->database_config());
		$update = DB::update('people')->set(['age' => 20])->order_by('name', 'DESC');
		$update->reset();

		$sql = $update->table('people')->set(['age' => 30])->where('id', '=', 2)->compile($db);

		$this->assertSame('UPDATE "people" SET "age" = 30 WHERE "id" = 2', $sql);
	}

	public function test_delete_reset_clears_order_by_and_limit()
	{
		$db = new Database_PDO('unittest_builder', $this->database_config());
		$delete = DB::delete('logs')->where('id', '=', 1)->order_by('id', 'ASC')->limit(1);
		$delete->reset();

		$sql = $delete->table('sessions')->where('expired', '=', 1)->compile($db);

		$this->assertSame('DELETE FROM "sessions" WHERE "expired" = 1', $sql);
	}

	public function test_join_reset_allows_on_after_using()
	{
		$db = new Database_PDO('unittest_builder', $this->database_config());
		$join = new Database_Query_Builder_Join('pets', 'LEFT');
		$join->using('person_id');
		$join->reset();

		// Join has no table setter, so reinitialise the existing builder.
		$join->__construct('visits');
		$join->on('people.id', '=', 'visits.person_id');

		$this->assertSame('JOIN "visits" ON ("people"."id" = "visits"."person_id")', $join->compile($db));
	}

	public function test_join_reset_clears_parameters()
	{
		$join = new Database_Query_Builder_Join('pets');
		$join->param(':person_id', 1);
		$join->reset();

		$this->assertSame([], self::readAttribute($join, '_parameters'));
	}

	public function test_join_reset_returns_same_instance()
	{
		$join = new Database_Query_Builder_Join('pets');

		$this->assertSame($join, $join->reset());
	}

	public function test_insert_select_uses_non_default_database()
	{
		$this->setEnvironment(['Database::$default' => 'unittest_builder_default']);
		$default = Database::instance('unittest_builder_default', $this->database_config('default_'));
		$reporting = Database::instance('unittest_builder_reporting', $this->database_config('reporting_'));

		try
		{
			$insert = DB::insert('archived_people', ['id'])->select(DB::select('id')->from('people'));
			$expected = 'INSERT INTO "reporting_archived_people" ("id") SELECT "id" FROM "reporting_people"';

			$this->assertSame($expected, $insert->compile($reporting));
			$this->assertSame($expected, $insert->compile('unittest_builder_reporting'));
		}
		finally
		{
			$reporting->disconnect();
			$default->disconnect();
		}
	}
}
