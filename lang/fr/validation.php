<?php

return [
    'required' => 'Renseignez le champ :attribute.',
    'string' => 'Saisissez du texte dans le champ :attribute.',
    'array' => 'Le champ :attribute doit être une liste.',
    'integer' => 'Saisissez un nombre entier dans le champ :attribute.',
    'boolean' => 'Choisissez oui ou non pour le champ :attribute.',
    'numeric' => 'Saisissez un nombre dans le champ :attribute.',
    'date' => 'Saisissez une date valide dans le champ :attribute.',
    'email' => 'Saisissez une adresse e-mail valide dans le champ :attribute.',
    'in' => 'Choisissez une valeur autorisée pour le champ :attribute.',
    'unique' => 'Cette valeur existe déjà pour le champ :attribute.',
    'exists' => 'La valeur choisie pour le champ :attribute n’existe pas.',
    'regex' => 'Le format du champ :attribute n’est pas valide.',
    'max' => [
        'array' => 'Le champ :attribute ne doit pas contenir plus de :max éléments.',
        'file' => 'Le fichier :attribute ne doit pas dépasser :max kilo-octets.',
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
        'file' => 'Le fichier :attribute doit faire au moins :min kilo-octets.',
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'attributes' => [
        'locale' => 'langue',
        'name' => 'nom',
        'password' => 'mot de passe',
    ],
];
