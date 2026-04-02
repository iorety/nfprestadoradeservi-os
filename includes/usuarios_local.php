<?php
// Configuração de usuários locais (sem banco de dados)
// Este arquivo define os usuários que podem acessar o sistema

return [
    [
        'id' => 1,
        'nome' => 'Administrador',
        'email' => 'admin@local.com',
        'senha' => 'admin123', // Senha simples (será hasheada no login)
        'tipo' => 'admin'
    ],
    [
        'id' => 2,
        'nome' => 'João Silva',
        'email' => 'joao@local.com',
        'senha' => 'joao123',
        'tipo' => 'usuario'
    ],
    [
        'id' => 3,
        'nome' => 'Maria Santos',
        'email' => 'maria@local.com',
        'senha' => 'maria123',
        'tipo' => 'usuario'
    ]
];
?>
