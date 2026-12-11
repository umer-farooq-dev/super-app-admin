<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\System\ValidationErrorService;
use App\Support\ApiEnvelope;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The panel's ajax validation-error shape (doc section 118).
 *
 * `Helpers::error_processor()`'s body moved to `ValidationErrorService::format()` and the helper
 * became a one-line delegate, because 47 files outside the refactor still call it.
 *
 * The interesting assertion here is the `translate()` one. A test built only on ordinary English
 * validation messages **cannot** detect the loss of `translate()`, because for those it is a
 * pass-through -- deleting the call changed nothing in a probe over eleven real panel endpoints.
 * The two cases that do detect it are a typographic apostrophe and surrounding whitespace, so those
 * are what this test pins.
 */
class ValidationErrorFormatterTest extends TestCase
{
    /**
     * Inputs chosen so that running this test never writes to `resources/lang/en/messages.php`.
     *
     * `translate()` persists any unknown key to that tracked file when `app.collect_translation_keys`
     * is on (it is, in development), and it memoises that flag in a `static`, so a test cannot turn
     * it off once any earlier code in the process has called `translate()`. The first version of this
     * test used "Name can’t be blank" and "  Padded message  ", which are not existing keys; every run
     * appended both to the tracked file, and the `TranslationKeyHygieneTest` family is built to
     * object to exactly that.
     *
     * Both pairs below fold onto keys that ALREADY EXIST: the curly apostrophe folds to the ASCII
     * one, the padding is trimmed. translate() then finds the key and writes nothing, and the two
     * inputs still discriminate translate() from a raw cast, which is the whole point.
     */
    private const CURLY = 'Add your provider’s official address for accurate location.';
    private const CURLY_FOLDED = "Add your provider's official address for accurate location.";
    private const PADDED = '  Permission denied  ';
    private const PADDED_TRIMMED = 'Permission denied';

    private function validator(array $data, array $rules, array $messages = [])
    {
        return Validator::make($data, $rules, $messages);
    }

    public function test_the_shape_is_a_code_and_message_list(): void
    {
        $errors = app(ValidationErrorService::class)->format(
            $this->validator(['name' => '', 'price' => 'abc'], ['name' => 'required', 'price' => 'numeric'])
        );

        $this->assertSame(['name', 'price'], array_column($errors, 'code'));

        foreach ($errors as $error) {
            $this->assertSame(['code', 'message'], array_keys($error));
            $this->assertIsString($error['message']);
        }
    }

    public function test_the_helper_still_answers_exactly_what_the_service_does(): void
    {
        foreach ([['name' => ''], ['name' => '', 'price' => 'abc'], []] as $data) {
            $rules = ['name' => 'required|string', 'price' => 'required|numeric'];

            $this->assertSame(
                Helpers::error_processor($this->validator($data, $rules)),
                app(ValidationErrorService::class)->format($this->validator($data, $rules)),
                'the helper must remain a pure delegate to the service'
            );
        }
    }

    /**
     * The messages go through `translate()`, which trims and folds typographic quotes to ASCII.
     *
     * This is the assertion that fails if the `translate()` call is ever dropped.
     */
    public function test_the_messages_are_translated_not_passed_through(): void
    {
        $curly = app(ValidationErrorService::class)->format(
            $this->validator(['name' => ''], ['name' => 'required'], ['name.required' => self::CURLY])
        );

        $this->assertSame(self::CURLY_FOLDED, $curly[0]['message'],
            'translate() folds the typographic apostrophe to ASCII; a raw pass-through would keep it');

        $padded = app(ValidationErrorService::class)->format(
            $this->validator(['x' => ''], ['x' => 'required'], ['x.required' => self::PADDED])
        );

        $this->assertSame(self::PADDED_TRIMMED, $padded[0]['message'],
            'translate() trims; a raw pass-through would keep the padding');
    }

    /**
     * Why this formatter was not merged into `ApiEnvelope::errorList()`.
     *
     * The two agree on an ordinary English message, which is what makes the merge tempting. They
     * disagree wherever `translate()` does more than pass the string through. If this test starts
     * failing because the two now agree on these inputs, the merge becomes worth revisiting.
     */
    public function test_it_is_not_interchangeable_with_the_api_envelope(): void
    {
        $plain = $this->validator(['name' => ''], ['name' => 'required']);
        $this->assertSame(
            app(ValidationErrorService::class)->format($plain),
            ApiEnvelope::errorList($plain->errors()->getMessages()),
            'on a plain English message the two are expected to agree'
        );

        $curly = $this->validator(['name' => ''], ['name' => 'required'], ['name.required' => self::CURLY]);
        $this->assertNotSame(
            app(ValidationErrorService::class)->format($curly),
            ApiEnvelope::errorList($curly->errors()->getMessages()),
            'the envelope does not translate, so it must keep the typographic apostrophe'
        );
    }
}
