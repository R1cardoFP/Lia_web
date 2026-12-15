# Lia

O repositório contém a aplicação web Laravel e a API Node.js como projetos separados:

- `frontend/` — Laravel, páginas Blade e compilação dos ficheiros de frontend.
- `api/` — API Node.js, respetivos testes e coleção do Postman.
- `docs/` — documentação partilhada do projeto e referências da API.

## Executar localmente com XAMPP

1. Inicia o Apache e o MySQL no XAMPP.
   Para gerar PDFs de reservas, confirma que `extension=gd` está ativa no `php.ini` do XAMPP e reinicia o Apache depois de a alterar.

2. Inicia a API Node.js num terminal:

```powershell
Set-Location C:\xampp\htdocs\lia\api
npm run dev
```

O endereço para verificar se a API está a funcionar é:

http://127.0.0.1:3001/health

3. Abre o site Laravel no navegador:

http://localhost/lia/frontend/public

## Como funciona o projeto

O Laravel é responsável por apresentar as páginas Blade e encaminhar as operações de dados para a API Node.js.

As rotas da API não estão registadas no Laravel.

## Comandos do projeto

Executa os comandos do Laravel e do Composer dentro da pasta `frontend/`.

Por exemplo:

```powershell
Set-Location C:\xampp\htdocs\lia\frontend
php artisan route:list
```

Executa os comandos da API Node.js dentro da pasta `api/`.

Executa os comandos de compilação dos ficheiros de frontend (Laravel Mix) dentro da pasta `frontend/`.

## Resumo da estrutura

- `frontend/` → aplicação Laravel e interface do utilizador.
- `api/` → servidor Node.js e funcionalidades da API.
- `docs/` → documentação do projeto.

Cada projeto tem os seus próprios comandos e deve ser executado a partir da respetiva pasta.
