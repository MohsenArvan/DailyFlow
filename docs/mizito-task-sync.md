# Manual Mizito task sync

One configured Mizito project → one DailyFlow user. Open tasks are copied into that user's selected local project (or left without a project). Only title, description and deadline are copied and refreshed. The import does not write to Mizito and does not change task status, recurrence, reminders or subtasks. Missing source tasks are not deleted; locally deleted tasks are not restored. Once imported, title, description and deadline are owned by the source: the next sync can overwrite local edits to those fields.

1. Run the previously tested [Mizito connector](https://github.com/Erfouni/mizito-ai-connector/tree/9de9701b249f59350bb836eee1315515b9f141bf) in its stateless Streamable HTTP mode (`MCP_TRANSPORT=streamable-http`). Keep it on localhost or a private network accessible to Laravel. Do not publish the MCP port, and set `MIZITO_ENABLE_WRITE=0`, `MIZITO_ENABLE_CRM=0` and `MIZITO_ENABLE_ADMIN=0`. Keep the test-account credential on that connector, not in DailyFlow or source control. The connector is unofficial; start with a test workspace.
2. Configure these values in DailyFlow's local runtime environment (never commit a real MCP URL or secret path):

   ```dotenv
   MIZITO_MCP_URL=http://127.0.0.1:8765/your-private-path
   MIZITO_PROJECT_ID=your-mizito-project-id
   MIZITO_DAILYFLOW_USER_ID=your-dailyflow-user-id
   # Optional numeric local project ID (must belong to the user):
   MIZITO_DAILYFLOW_PROJECT_ID=
   ```

   If Laravel runs in Docker, use the connector's hostname on a private shared network rather than `127.0.0.1` for a separate container. Reload cached Laravel configuration after changes.
3. On the intended DailyFlow database, run `php artisan migrate`, then `php artisan mizito:sync-tasks`. If DailyFlow runs in Docker, use `docker compose exec app php artisan …`. Repeat the command to refresh. The command reports created, updated, unchanged and skipped totals.

No job is scheduled. A failed page or invalid task aborts before local writes begin. Time-bearing deadlines are converted to the configured user's time zone; calendar-only dates are preserved. Run the integration tests with an isolated database, for example `DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= APP_ENV=testing vendor/bin/pest tests/Feature/Task/MizitoSyncTest.php`. The tests use fake MCP responses; they do not require a live account.
