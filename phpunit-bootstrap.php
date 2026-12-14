<?php
/**
 * Bootstrap for Konine's own test suite (see phpunit.xml).
 *
 * It loads the standard unittest bootstrap, then reports PHP deprecations to
 * PHPUnit, so new deprecations fail Konine's CI. Applications should keep
 * using modules/unittest/bootstrap.php, which is unchanged and keeps
 * E_DEPRECATED masked, so upgrading does not change how their tests behave.
 *
 * Deprecations raised while the standard bootstrap itself runs (loading the
 * framework and modules) are still masked.
 *
 * @package    Kohana/Unittest
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
require __DIR__.'/modules/unittest/bootstrap.php';

error_reporting(E_ALL);

/**
 * Report PHP deprecations to PHPUnit instead of throwing them.
 *
 * Kohana::init() registers Kohana::error_handler(), which turns every error
 * into an ErrorException. PHPUnit only installs its own error handler when
 * no other handler is active, so it never sees deprecations. Forward those
 * to PHPUnit while a test is running, so they are listed, can be recorded in
 * the baseline (phpunit-baseline.xml) and fail the run when new. All other
 * errors, and deprecations outside a test, go to the previous handler, as
 * they do in an application.
 *
 * Regenerate the baseline on the newest supported PHP version, which reports
 * the most deprecations, with:
 *
 *     vendor/bin/phpunit --generate-baseline phpunit-baseline.xml
 */
$previous = set_error_handler(function ($code, $error, $file, $line) use (&$previous)
{
	if (($code & (E_DEPRECATED | E_USER_DEPRECATED)) AND (error_reporting() & $code)
		AND class_exists('PHPUnit\Runner\ErrorHandler'))
	{
		try
		{
			PHPUnit\Runner\ErrorHandler::instance()($code, $error, $file, $line);

			return TRUE;
		}
		catch (PHPUnit\Event\Code\NoTestCaseObjectOnCallStackException $e)
		{
			// Loading a test file, a data provider or setUpBeforeClass()
		}
	}

	// Without a previous handler, PHP's own error handling continues
	return $previous ? $previous($code, $error, $file, $line) : FALSE;
});
