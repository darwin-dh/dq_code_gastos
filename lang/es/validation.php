<?php

// Only the rules used by this app; anything missing falls back to English.
return [
    'confirmed' => 'La confirmación del :attribute no coincide.',
    'current_password' => 'El PIN actual no es correcto.',
    'digits' => 'El :attribute debe tener :digits dígitos.',
    'email' => 'El :attribute debe ser un correo válido.',
    'lowercase' => 'El :attribute debe estar en minúsculas.',
    'max' => [
        'string' => 'El :attribute admite hasta :max caracteres.',
        'file' => 'El :attribute puede pesar hasta :max KB.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El :attribute debe ser texto.',
    'unique' => 'Ese :attribute ya está registrado.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo',
        'password' => 'PIN',
        'current_password' => 'PIN actual',
    ],
];
