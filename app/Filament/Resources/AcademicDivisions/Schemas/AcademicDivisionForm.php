<?php

namespace App\Filament\Resources\AcademicDivisions\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AcademicDivisionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('campus_id')
                    ->relationship('campus', 'name')
                    ->required(),
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required()
                ),
                TextInput::make('acronym')
                    ->maxLength(20)
                    ->regex(FormValidationRules::PATTERN_CODE)
                    ->validationMessages([
                        'regex' => 'El acrónimo solo permite letras, números, guiones y guiones bajos.',
                    ]),
            ]);
    }
}
