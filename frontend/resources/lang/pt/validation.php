<?php

return [
    'accepted'             => 'O campo :attribute deve ser aceite.',
    'confirmed'            => 'A confirmação do campo :attribute não coincide.',
    'date'                 => 'O campo :attribute não é uma data válida.',
    'date_format'          => 'O campo :attribute não respeita o formato :format.',
    'digits'               => 'O campo :attribute deve conter exatamente :digits dígitos.',
    'email'                => 'Indique um endereço de email válido.',
    'image'                => 'O ficheiro :attribute deve ser uma imagem.',
    'integer'              => 'O campo :attribute deve ser um número inteiro.',
    'max'                  => [
        'numeric' => 'O campo :attribute não pode ser superior a :max.',
        'file'    => 'O ficheiro :attribute não pode exceder :max kilobytes.',
        'string'  => 'O campo :attribute não pode exceder :max caracteres.',
        'array'   => 'O campo :attribute não pode ter mais de :max itens.',
    ],
    'mimes'                => 'O ficheiro :attribute deve ser do tipo: :values.',
    'min'                  => [
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'file'    => 'O ficheiro :attribute deve ter pelo menos :min kilobytes.',
        'string'  => 'O campo :attribute deve ter pelo menos :min caracteres.',
        'array'   => 'O campo :attribute deve ter pelo menos :min itens.',
    ],
    'numeric'              => 'O campo :attribute deve ser um número.',
    'required'             => 'O campo :attribute é obrigatório.',
    'string'               => 'O campo :attribute deve ser texto.',
    'unique'               => 'O valor indicado para :attribute já se encontra registado.',

    'attributes' => [
        'name'                  => 'nome',
        'email'                 => 'email',
        'phone'                 => 'telemóvel',
        'password'              => 'palavra-passe',
        'password_confirmation' => 'confirmação da palavra-passe',
        'description'           => 'descrição',
        'start_date'            => 'data de início',
        'end_date'              => 'data de fim',
        'image'                 => 'imagem',
    ],
];
