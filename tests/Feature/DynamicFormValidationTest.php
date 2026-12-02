<?php

namespace Tests\Feature;

use App\Models\DynamicFormField;
use App\Support\FormValidationRules;
use Database\Seeders\DynamicFormSeeder;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DynamicFormValidationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_default_validation_rules_for_all_forms(): void
    {
        $this->seed(DynamicFormSeeder::class);

        $sgcDescription = DynamicFormField::whereHas('step.form', fn ($q) => $q->where('name', 'SGC'))
            ->where('name', 'description')
            ->first();

        $this->assertNotNull($sgcDescription);
        $this->assertSame(30, $sgcDescription->validation_rules['min_length']);
        $this->assertSame(2000, $sgcDescription->validation_rules['max_length']);
        $this->assertSame(
            FormValidationRules::RULE_ALPHANUMERIC_PUNCTUATION,
            $sgcDescription->validation_rules['character_rule']
        );

        $generoNarrative = DynamicFormField::whereHas('step.form', fn ($q) => $q->where('name', 'GENERO'))
            ->where('name', 'chronological_narrative')
            ->first();

        $this->assertNotNull($generoNarrative);
        $this->assertSame(100, $generoNarrative->validation_rules['min_length']);
        $this->assertSame(5000, $generoNarrative->validation_rules['max_length']);

        $infraDescription = DynamicFormField::whereHas('step.form', fn ($q) => $q->where('name', 'INFRAESTRUCTURA'))
            ->where('name', 'description')
            ->first();

        $this->assertNotNull($infraDescription);
        $this->assertSame(30, $infraDescription->validation_rules['min_length']);
    }

    #[Test]
    public function it_validates_letters_spaces_and_alphanumeric_punctuation_regex_rules(): void
    {
        $lettersDef = FormValidationRules::regexDefinition(FormValidationRules::RULE_LETTERS_SPACES);
        $this->assertNotNull($lettersDef);

        $this->assertTrue(Validator::make(
            ['name' => 'María José Pérez-López'],
            ['name' => ['regex:' . $lettersDef['pattern']]]
        )->passes());

        $this->assertFalse(Validator::make(
            ['name' => 'Juan123 <script>'],
            ['name' => ['regex:' . $lettersDef['pattern']]]
        )->passes());

        $textDef = FormValidationRules::regexDefinition(FormValidationRules::RULE_ALPHANUMERIC_PUNCTUATION);
        $this->assertNotNull($textDef);

        $this->assertTrue(Validator::make(
            ['desc' => 'El proyector del aula B-201 no enciende desde las 10:00 hrs. ¿Pueden revisarlo?'],
            ['desc' => ['regex:' . $textDef['pattern']]]
        )->passes());

        $this->assertFalse(Validator::make(
            ['desc' => 'Texto inválido <script>alert(1)</script>'],
            ['desc' => ['regex:' . $textDef['pattern']]]
        )->passes());
    }

    #[Test]
    public function it_applies_validation_rules_and_limits_to_filament_components(): void
    {
        $textField = new DynamicFormField([
            'name' => 'reported_person_name',
            'label' => 'Nombre',
            'type' => 'text',
            'is_required' => true,
            'validation_rules' => [
                'min_length' => 3,
                'max_length' => 150,
                'min_words' => 2,
                'character_rule' => FormValidationRules::RULE_LETTERS_SPACES,
            ],
        ]);

        $textComponent = TextInput::make('reported_person_name');
        FormValidationRules::applyToComponent($textComponent, $textField);

        $this->assertSame(3, $textComponent->getMinLength());
        $this->assertSame(150, $textComponent->getMaxLength());
        $this->assertNotEmpty($textComponent->getValidationRules());

        $textareaField = new DynamicFormField([
            'name' => 'description',
            'label' => 'Descripción',
            'type' => 'textarea',
            'is_required' => true,
            'validation_rules' => [
                'min_length' => 30,
                'max_length' => 2000,
                'character_rule' => FormValidationRules::RULE_ALPHANUMERIC_PUNCTUATION,
            ],
        ]);

        $textareaComponent = Textarea::make('description');
        FormValidationRules::applyToComponent($textareaComponent, $textareaField);

        $this->assertSame(30, $textareaComponent->getMinLength());
        $this->assertSame(2000, $textareaComponent->getMaxLength());

        $dateField = new DynamicFormField([
            'name' => 'incident_date',
            'label' => 'Fecha',
            'type' => 'date',
            'validation_rules' => [
                'character_rule' => FormValidationRules::RULE_NO_FUTURE_DATE,
            ],
        ]);

        $dateComponent = DatePicker::make('incident_date');
        FormValidationRules::applyToComponent($dateComponent, $dateField);

        $this->assertNotNull($dateComponent->getMaxDate());
    }

    #[Test]
    public function it_applies_catalog_and_phone_code_patterns_correctly(): void
    {
        $catalogInput = FormValidationRules::applyCatalogTextValidation(
            TextInput::make('name')->required()
        );

        $this->assertSame(2, $catalogInput->getMinLength());
        $this->assertSame(255, $catalogInput->getMaxLength());

        $this->assertTrue(Validator::make(
            ['phone' => '9831234567'],
            ['phone' => ['regex:' . FormValidationRules::PATTERN_DIGITS_ONLY, 'min:10', 'max:15']]
        )->passes());

        $this->assertFalse(Validator::make(
            ['phone' => '983-abc-4567'],
            ['phone' => ['regex:' . FormValidationRules::PATTERN_DIGITS_ONLY, 'min:10', 'max:15']]
        )->passes());

        $this->assertTrue(Validator::make(
            ['acronym' => 'DCEA-01'],
            ['acronym' => ['regex:' . FormValidationRules::PATTERN_CODE]]
        )->passes());

        $this->assertFalse(Validator::make(
            ['acronym' => 'DCEA <01>'],
            ['acronym' => ['regex:' . FormValidationRules::PATTERN_CODE]]
        )->passes());
    }
}
