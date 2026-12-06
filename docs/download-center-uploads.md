# Download center uploads

Admin: `/admin/downloads`; public library: `/downloads`.

The existing center supports categories, cover images, short/full descriptions, version, platform, featured items, publication control, search, pagination and download counting. Main files are stored on the private local disk and streamed as attachments; images use the public disk.

## Production upload configuration

Livewire and DownloadCenter allow main files up to 100 MiB and covers up to 5 MiB. Browser file selection is NOT upload completion. Wait for the green received-file message before saving. The form blocks saving during upload and shows upload failures separately.

`public/.user.ini` supplies PHP-FPM/CGI limits:

```
upload_max_filesize = 100M
post_max_size = 110M
max_input_time = 300
max_execution_time = 300
```

PHP CLI and Apache mod_php do not use `.user.ini`. Configure the active web PHP ini or hosting control panel when required. PHP-FPM can take its user_ini cache lifetime (often 300 seconds) to pick up the file; hosting policy may override it. The admin form displays the web request's actual PHP limits.

For Nginx, set the site/server block:

```
client_max_body_size 110m;
```

Validate configuration and reload through your hosting/server administration workflow. Ensure any upstream reverse proxy/CDN also allows the body size and upload duration. Do not modify production server config without approval.

Check `storage/app` permissions, free disk space, public storage symlink for covers (`php artisan storage:link` where needed), and HTTPS APP_URL/proxy settings if Livewire's signed temporary upload returns 401/403. A 413 commonly indicates a proxy/web-server body-size limit; 422 commonly indicates upload validation.

The new settings do not retroactively repair an upload that already failed: select the file again after deployment.

## Regression checks

`php artisan test --filter=DownloadCenterTest`

The tests use in-memory SQLite and fake storage, never the production database. These tests verify server-side uploads and validation, not browser networking/PHP-FPM/Nginx configuration. Verify an actual >2 MiB upload in the production browser after changing hosting settings.
