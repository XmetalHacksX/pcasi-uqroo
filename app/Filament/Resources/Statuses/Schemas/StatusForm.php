<?php

namespace App\Filament\Resources\Statuses\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class StatusForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required()->unique(ignoreRecord: true),
                    min: 2,
                    max: 50
                ),
                TextInput::make('color')
                    ->required()
                    ->maxLength(30)
                    ->regex(FormValidationRules::PATTERN_CODE)
                    ->validationMessages([
                        'regex' => 'El color solo permite letras, números, guiones y guiones bajos.',
                    ]),
                Toggle::make('is_closed')
                    ->required(),
            ]);
    }
}
