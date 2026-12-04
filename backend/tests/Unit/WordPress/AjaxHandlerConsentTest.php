<?php
declare(strict_types=1);

namespace Tests\Unit\WordPress;

use PHPUnit\Framework\TestCase;

/**
 * The plugin's submit handler must check required consents against the published survey, as save.php does.
 *
 * Until 3.2.2 it loaded the form with ensure() (configuration only): SurveySource then read the file in
 * frontend/surveys/, and without a file AnmeldungService skipped the consent check altogether. The handler needs
 * WordPress to run, so this checks its source: the survey is loaded before it goes to the submission.
 */
class AjaxHandlerConsentTest extends TestCase
{
    private const HANDLER = __DIR__ . '/../../../../wordpress-plugin/includes/class-ajax-handler.php';

    private function submitHandler(): string
    {
        $code = (string)file_get_contents(self::HANDLER);
        $start = strpos($code, 'public function handle_submit()');
        $end = strpos($code, 'public function', (int)$start + 1);
        $this->assertNotFalse($start, 'handle_submit() not found');

        return substr($code, (int)$start, $end === false ? null : $end - (int)$start);
    }

    public function testSubmitLoadsTheFormWithItsSurvey(): void
    {
        $this->assertStringContainsString('Form_Config_Loader::ensure_with_survey($form_key)', $this->submitHandler());
    }

    public function testSubmitDoesNotLoadTheConfigurationAlone(): void
    {
        $this->assertStringNotContainsString('Form_Config_Loader::ensure($form_key)', $this->submitHandler());
    }

    public function testTheSurveyIsLoadedBeforeItGoesToTheConsentCheck(): void
    {
        $handler = $this->submitHandler();
        $load = strpos($handler, 'ensure_with_survey(');
        $use = strpos($handler, 'SurveySource::decoded(');

        $this->assertNotFalse($use, 'the submission gets the survey for the consent check');
        $this->assertNotFalse($load);
        $this->assertLessThan($use, $load);
    }
}
