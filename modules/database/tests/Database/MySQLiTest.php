<?php

/**
 * Tests for MySQLi column metadata.
 *
 * @package    Kohana/Database
 * @group      kohana
 * @group      kohana.database
 * @category   Test
 * @author     Kohana Team
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
class Kohana_Database_MySQLiTest extends Unittest_TestCase
{
	/**
	 * @test
	 * @covers Database_MySQLi::list_columns
	 */
	public function test_list_columns_reads_float_precision_and_optional_scale()
	{
		$row = [
			'Default' => NULL,
			'Null' => 'YES',
			'Comment' => '',
			'Extra' => '',
			'Key' => '',
			'Privileges' => '',
		];

		$db = $this->getMockBuilder(Database_MySQLi::class)
			->disableOriginalConstructor()
			->onlyMethods(['query'])
			->getMock();
		$db->expects($this->once())
			->method('query')
			->with(Database::SELECT, 'SHOW FULL COLUMNS FROM `test`', FALSE)
			->willReturn([
				['Field' => 'plain', 'Type' => 'float'] + $row,
				['Field' => 'single', 'Type' => 'float(24)'] + $row,
				['Field' => 'scaled', 'Type' => 'float(10,2)'] + $row,
			]);

		$columns = $db->list_columns('`test`', NULL, FALSE);

		$this->assertArrayNotHasKey('numeric_precision', $columns['plain']);
		$this->assertArrayNotHasKey('numeric_scale', $columns['plain']);
		$this->assertSame('24', $columns['single']['numeric_precision']);
		$this->assertArrayHasKey('numeric_scale', $columns['single']);
		$this->assertNull($columns['single']['numeric_scale']);
		$this->assertSame('10', $columns['scaled']['numeric_precision']);
		$this->assertSame('2', $columns['scaled']['numeric_scale']);
	}
}
