<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('building_id')
                    ->relationship('building', 'name')
                    ->required(),
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required()
                ),
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('type'),
                    min: 2,
                    max: 50
                ),
            ]);
    }
}
