# Lia

The repository contains the Laravel web application and the Node.js API as separate projects:

- `frontend/` — Laravel, Blade views, and frontend asset build.
- `api/` — Node.js API, its tests, and Postman collection.
- `docs/` — shared project and API reference documentation.

## Run locally with XAMPP

1. Start Apache and MySQL in XAMPP.
2. Start the Node API in a terminal:

   ```powershell
   Set-Location C:\xampp\htdocs\lia\api
   npm run dev
   ```

   The API health check is `http://127.0.0.1:3001/health`.
3. Open the Laravel site at `http://localhost/lia/frontend/public`.

Laravel serves the Blade pages and forwards data operations to the Node API. Laravel API routes are not registered.

## Project commands

Run Laravel and Composer commands from `frontend/`, for example:

```powershell
Set-Location C:\xampp\htdocs\lia\frontend
php artisan route:list
```

Run Node API commands from `api/`. Run Laravel Mix asset commands from `frontend/`.
