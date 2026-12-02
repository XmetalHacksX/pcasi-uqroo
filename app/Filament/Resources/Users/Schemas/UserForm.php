<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Support\FormValidationRules;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('name')->required(),
                    min: 3,
                    max: 255,
                    rule: FormValidationRules::RULE_LETTERS_SPACES
                ),

                TextInput::make('email')
                    ->label('Correo electrónico')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                TextInput::make('azure_id')
                    ->label('Azure ID')
                    ->disabled(),

                FormValidationRules::applyCatalogTextValidation(
                    TextInput::make('user_type')->label('Tipo de Usuario'),
                    min: 2,
                    max: 50
                ),

                // --- CAMPO CORREGIDO ---
                Select::make('roles')
                    ->relationship('roles', 'name')
                    ->multiple() // Esto ya permite seleccionar varios y los muestra como bloques
                    ->preload()
                    ->searchable(),

                    // 🔥 AQUÍ AGREGAMOS LA ASIGNACIÓN DE CAMPUS 🔥
                Select::make('campuses')
                    ->relationship('campuses', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->label('Campus Asignados')
                    ->helperText('Solo para Responsables. Déjalo en blanco para usuarios que únicamente reportan.'),

                Toggle::make('is_active')
                    ->label('¿Está activo?')
                    ->required()
                    ->default(true),
            ]);
    }
}
