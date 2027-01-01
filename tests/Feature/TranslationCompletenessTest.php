<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class TranslationCompletenessTest extends TestCase
{
    public function test_english_and_arabic_dictionaries_have_exact_key_parity(): void
    {
        $enPath = base_path('lang/en.json');
        $arPath = base_path('lang/ar.json');

        $this->assertFileExists($enPath, 'lang/en.json must exist');
        $this->assertFileExists($arPath, 'lang/ar.json must exist');

        $en = json_decode((string) file_get_contents($enPath), true, 512, JSON_THROW_ON_ERROR);
        $ar = json_decode((string) file_get_contents($arPath), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($en);
        $this->assertIsArray($ar);

        $missingInAr = array_diff_key($en, $ar);
        $missingInEn = array_diff_key($ar, $en);

        $this->assertEmpty(
            $missingInAr,
            'The following keys are in lang/en.json but missing from lang/ar.json: '.implode(', ', array_keys($missingInAr))
        );

        $this->assertEmpty(
            $missingInEn,
            'The following keys are in lang/ar.json but missing from lang/en.json: '.implode(', ', array_keys($missingInEn))
        );

        foreach ($en as $key => $val) {
            $this->assertNotEmpty($val, "Value for key [{$key}] in lang/en.json cannot be empty");
        }

        foreach ($ar as $key => $val) {
            $this->assertNotEmpty($val, "Value for key [{$key}] in lang/ar.json cannot be empty");
        }
    }

    public function test_stitch_implemented_vue_components_have_all_translation_keys_in_dictionaries(): void
    {
        $components = [
            resource_path('js/Layouts/ClinicLayout.vue'),
            resource_path('js/Pages/Dashboard.vue'),
            resource_path('js/Pages/Staff/Index.vue'),
            resource_path('js/Pages/Visits/Show.vue'),
            resource_path('js/Components/MedicalAlertBanner.vue'),
            resource_path('js/Pages/Clients/Create.vue'),
            resource_path('js/Pages/Clients/Edit.vue'),
            resource_path('js/Pages/Clients/Index.vue'),
            resource_path('js/Pages/Clients/Show.vue'),
            resource_path('js/Pages/Patients/Create.vue'),
            resource_path('js/Pages/Patients/Edit.vue'),
            resource_path('js/Pages/Patients/Index.vue'),
            resource_path('js/Components/QuickAddClientModal.vue'),
            resource_path('js/Pages/Inventory/Create.vue'),
            resource_path('js/Pages/Inventory/Index.vue'),
            resource_path('js/Pages/Reproductive/Index.vue'),
            resource_path('js/Pages/Reproductive/Create.vue'),
            resource_path('js/Pages/Reproductive/Edit.vue'),
            resource_path('js/Pages/Reproductive/Show.vue'),
            resource_path('js/Components/MedicationCourseModal.vue'),
            resource_path('js/Components/MedicationSchedulePanel.vue'),
            resource_path('js/Pages/Cases/Show.vue'),
            resource_path('js/Pages/Settings/Index.vue'),
            resource_path('js/Pages/Visits/Create.vue'),
            resource_path('js/Pages/Visits/Edit.vue'),
            resource_path('js/Pages/Patients/Show.vue'),
            resource_path('js/Pages/ClinicalPlan/Index.vue'),
            resource_path('js/Pages/Services/Index.vue'),
            resource_path('js/Components/CareTaskModal.vue'),
        ];

        $en = json_decode((string) file_get_contents(base_path('lang/en.json')), true, 512, JSON_THROW_ON_ERROR);
        $ar = json_decode((string) file_get_contents(base_path('lang/ar.json')), true, 512, JSON_THROW_ON_ERROR);

        $missingKeys = [];

        foreach ($components as $filePath) {
            $this->assertFileExists($filePath);
            $content = (string) file_get_contents($filePath);

            // Match $t('...') and trans('...') with single quotes
            preg_match_all('/(?:\$t|trans)\(\s*\'([^\']+)\'/u', $content, $singleQuotes);
            // Match $t("...") and trans("...") with double quotes
            preg_match_all('/(?:\$t|trans)\(\s*"([^"]+)"/u', $content, $doubleQuotes);

            $extractedKeys = array_unique(array_merge($singleQuotes[1] ?? [], $doubleQuotes[1] ?? []));

            foreach ($extractedKeys as $key) {
                if (! array_key_exists($key, $en) || ! array_key_exists($key, $ar)) {
                    $missingKeys[] = '['.basename($filePath)."] {$key}";
                }
            }
        }

        $this->assertEmpty(
            $missingKeys,
            'The following extracted translation keys are missing from lang/en.json or lang/ar.json: '.implode("\n", $missingKeys)
        );
    }

    public function test_validation_attributes_have_exact_en_ar_parity_and_non_empty_values(): void
    {
        $enPath = base_path('lang/en/attributes.php');
        $arPath = base_path('lang/ar/attributes.php');

        $this->assertFileExists($enPath);
        $this->assertFileExists($arPath);

        $en = require $enPath;
        $ar = require $arPath;

        $this->assertIsArray($en);
        $this->assertIsArray($ar);

        $missingInAr = array_diff_key($en, $ar);
        $missingInEn = array_diff_key($ar, $en);

        $this->assertEmpty($missingInAr, 'Missing in lang/ar/attributes.php: '.implode(', ', array_keys($missingInAr)));
        $this->assertEmpty($missingInEn, 'Missing in lang/en/attributes.php: '.implode(', ', array_keys($missingInEn)));

        foreach ($en as $key => $val) {
            $this->assertNotEmpty($val, "Empty EN attribute label for [{$key}]");
        }
        foreach ($ar as $key => $val) {
            $this->assertNotEmpty($val, "Empty AR attribute label for [{$key}]");
        }
    }

    public function test_validation_rules_have_exact_en_ar_parity(): void
    {
        $en = require base_path('lang/en/validation.php');
        $ar = require base_path('lang/ar/validation.php');

        $this->assertEmpty(array_diff_key($en, $ar), 'Missing validation keys in lang/ar/validation.php');
        $this->assertEmpty(array_diff_key($ar, $en), 'Missing validation keys in lang/en/validation.php');
    }

    public function test_nested_validation_attributes_translate_cleanly_in_arabic_and_english(): void
    {
        $originalLocale = app()->getLocale();

        app()->setLocale('ar');
        $arValidator = Validator::make(
            ['items' => [['batch_number' => '', 'expiration_date' => '2020-01-01']]],
            ['items.*.batch_number' => ['required'], 'items.*.expiration_date' => ['required', 'date', 'after:today']]
        );
        $this->assertTrue($arValidator->fails());
        $arBatchMsg = $arValidator->errors()->first('items.0.batch_number');
        $arExpMsg = $arValidator->errors()->first('items.0.expiration_date');
        $this->assertStringContainsString('رقم التشغيلة في البند رقم 1', $arBatchMsg);
        $this->assertStringNotContainsString('items.0.batch_number', $arBatchMsg);
        $this->assertStringContainsString('تاريخ الصلاحية في البند رقم 1', $arExpMsg);
        $this->assertStringNotContainsString('items.0.expiration_date', $arExpMsg);

        app()->setLocale('en');
        $enValidator = Validator::make(
            ['items' => [['batch_number' => '', 'expiration_date' => '2020-01-01']]],
            ['items.*.batch_number' => ['required'], 'items.*.expiration_date' => ['required', 'date', 'after:today']]
        );
        $this->assertTrue($enValidator->fails());
        $enBatchMsg = $enValidator->errors()->first('items.0.batch_number');
        $this->assertStringContainsString('Batch Number (Item #1)', $enBatchMsg);
        $this->assertStringNotContainsString('items.0.batch_number', $enBatchMsg);

        app()->setLocale($originalLocale);
    }

    public function test_landlord_blade_views_have_all_translation_keys_in_dictionaries(): void
    {
        $views = [
            resource_path('views/layouts/landlord.blade.php'),
            resource_path('views/landlord/auth/login.blade.php'),
            resource_path('views/landlord/dashboard.blade.php'),
            resource_path('views/landlord/create.blade.php'),
            resource_path('views/landlord/edit.blade.php'),
            resource_path('views/landlord/show.blade.php'),
            resource_path('views/landlord/plans/index.blade.php'),
            resource_path('views/landlord/plans/create.blade.php'),
            resource_path('views/landlord/plans/edit.blade.php'),
            resource_path('views/landlord/profile/edit.blade.php'),
            resource_path('views/landlord/admins/index.blade.php'),
            resource_path('views/landlord/admins/create.blade.php'),
            resource_path('views/landlord/admins/edit.blade.php'),
        ];

        $en = json_decode((string) file_get_contents(base_path('lang/en.json')), true, 512, JSON_THROW_ON_ERROR);
        $ar = json_decode((string) file_get_contents(base_path('lang/ar.json')), true, 512, JSON_THROW_ON_ERROR);

        $missingKeys = [];

        foreach ($views as $filePath) {
            $this->assertFileExists($filePath);
            $content = (string) file_get_contents($filePath);

            preg_match_all('/__\(\s*\'([^\']+)\'/u', $content, $singleQuotes);
            preg_match_all('/__\(\s*"([^"]+)"/u', $content, $doubleQuotes);

            $extractedKeys = array_unique(array_merge($singleQuotes[1] ?? [], $doubleQuotes[1] ?? []));

            foreach ($extractedKeys as $key) {
                if (! array_key_exists($key, $en) || ! array_key_exists($key, $ar)) {
                    $missingKeys[] = '['.basename($filePath)."] {$key}";
                }
            }
        }

        $this->assertEmpty(
            $missingKeys,
            'The following Landlord Blade translation keys are missing from lang/en.json or lang/ar.json: '.implode("\n", $missingKeys)
        );
    }
}
