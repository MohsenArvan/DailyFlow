# Mizito in DailyFlow settings

Apply the DailyFlow migrations in the intended environment (`docker compose exec app php artisan migrate` for the Docker development setup). Open **تنظیمات ← اتصال میزیتو**, enter your own Mizito session token, then select **تست اتصال**. Choose a Mizito project and an optional DailyFlow project for new tasks, then select **همگام‌سازی تسک‌ها**. An identical second sync does not create duplicates. After setup the token field is hidden. Use **بررسی مجدد اتصال** to test the saved credential, **تعویض توکن** to replace it, or **قطع اتصال** to remove it.

The settings flow uses the fixed Mizito HTTPS host from the Laravel server; it does not require the separate MCP connector or its environment variables. The [manual CLI setup](mizito-task-sync.md) remains available separately. No background job runs. Only open tasks are copied; title, description and deadline are refreshed, but status, reminders, repeat rules and already imported task placement are not changed. Disconnecting removes the saved credential without touching imported tasks.

The session token belongs to the currently active Mizito workspace and is stored encrypted with DailyFlow's application key after a successful test. Use HTTPS for DailyFlow outside local development, keep a backup of the application key, and do not send the token in chat or enable request-body logging for this endpoint. If the session expires or the workspace changes, re-test with a fresh token. Mizito's underlying API is unofficial and has not been verified with a live account for this setup.

Tests use fake upstream responses and an isolated SQLite database:

```sh
DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= APP_ENV=testing vendor/bin/pest tests/Feature/Task/MizitoSettingsTest.php tests/Feature/Task/MizitoSyncTest.php
```
