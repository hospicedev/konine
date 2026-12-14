<?php
/**
 * Tests for the GD image driver.
 *
 * @package    Kohana/Image
 * @group      kohana
 * @group      kohana.image
 * @category   Test
 * @author     Kohana Team
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
class Kohana_Image_GDTest extends Unittest_TestCase {

	/**
	 * @var  array  temporary image files created by a test
	 */
	protected $_files = [];

	public function setUp(): void
	{
		parent::setUp();

		if ( ! extension_loaded('gd'))
		{
			$this->markTestSkipped('The GD extension is not available.');
		}
	}

	public function tearDown(): void
	{
		foreach ($this->_files as $file)
		{
			if (is_file($file))
			{
				unlink($file);
			}
		}

		parent::tearDown();
	}

	/**
	 * Creates a solid-colour PNG file and returns its path.
	 *
	 * @param   integer  $size  width and height in pixels
	 * @param   array    $rgb   red, green and blue values
	 * @return  string
	 */
	protected function create_png($size, array $rgb)
	{
		$file = Kohana::$cache_dir.'/konine_gd_test_'.count($this->_files).'.png';

		$image = imagecreatetruecolor($size, $size);
		imagefill($image, 0, 0, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
		imagepng($image, $file);

		$this->_files[] = $file;

		return $file;
	}

	/**
	 * @test
	 * @covers Image_GD::_do_watermark
	 */
	public function test_watermark_copies_overlay_onto_image()
	{
		if ( ! function_exists('imagelayereffect'))
		{
			$this->markTestSkipped('Watermarks require the bundled version of GD.');
		}

		$image = Image::factory($this->create_png(20, [255, 255, 255]), 'GD');
		$watermark = Image::factory($this->create_png(10, [0, 0, 0]), 'GD');

		$this->assertSame($image, $image->watermark($watermark, 0, 0, 100));

		$result = imagecreatefromstring($image->render('png'));

		$this->assertSame(0x000000, imagecolorat($result, 5, 5) & 0xFFFFFF, 'Watermarked area is black');
		$this->assertSame(0xFFFFFF, imagecolorat($result, 15, 15) & 0xFFFFFF, 'Area outside the watermark is unchanged');
	}

}
