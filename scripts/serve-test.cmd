@echo off
rem The CRM on the TEST databases (crm_test_*), port 8101: try screens by hand without touching real data.
cd /d %~dp0..
set DB_DATABASE=crm_test_central
set TENANT_DB_PREFIX=crm_test_t_
set APP_URL=http://localhost:8101
set SESSION_COOKIE=crm_test_session
C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe artisan serve --port=8101 --no-reload
