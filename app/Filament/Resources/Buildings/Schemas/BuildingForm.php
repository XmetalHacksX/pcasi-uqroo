<?php

namespace App\Filament\Resources\Buildings\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class BuildingForm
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
            ]);
    }
}
