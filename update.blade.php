version: '3.8'
@php
  $domain = ($mappedDomains['app'][0] ?? null)?->domain ?: 'localhost';
  // MedicalOS's Laravel configuration. There is no .env: Laravel reads these as
  // real environment variables. app, cron, queue and medicalos_setup all get the
  // same values. A variable set for the app container on the Environment
  // Variables page wins over the value here, in every one of them.
  $laravelEnv = [
      'APP_NAME' => 'MedicalOS',
      'APP_ENV' => 'production',
      'APP_DEBUG' => 'false',
      'APP_URL' => 'https://'.$domain,
      // Derived, not generated: MedicalOS encrypts patient identifiers (CNIC,
      // contact numbers) with it, and a new key on any deploy would leave every
      // one of them unreadable.
      'APP_KEY' => 'base64:'.base64_encode(hash_hmac('sha256', 'medicalos:app_key:'.$teamApp->id, (string) config('app.key'), true)),
      'LOG_CHANNEL' => 'stderr',
      'DB_CONNECTION' => 'mysql',
      'DB_HOST' => $teamApp->db_host,
      'DB_PORT' => (int) ($teamApp->db_port ?: 3306),
      'DB_DATABASE' => $teamApp->db_name,
      'DB_USERNAME' => $teamApp->db_user,
      'DB_PASSWORD' => $teamApp->db_password,
      'REDIS_HOST' => \App\Utilities\Docker\RedisConnection::host($teamApp),
      'REDIS_PORT' => \App\Utilities\Docker\RedisConnection::port($teamApp),
      ...\App\Utilities\Docker\RedisConnection::passwordVariable($teamApp, 'REDIS_PASSWORD'),
      'CACHE_STORE' => 'redis',
      'QUEUE_CONNECTION' => 'redis',
      'SESSION_DRIVER' => 'redis',
      // Traefik terminates HTTPS in front of the app.
      'SESSION_SECURE_COOKIE' => 'true',
      // Not part of this stack: ONLYOFFICE Docs needs 2 cores and 4 GB on its own.
      'ONLYOFFICE_ENABLED' => 'false',
  ];
  $appEnv = $envVariables['app'] ?? [];
@endphp

services:

  {{-- One shot, on every deploy: creates the first administrator and fills in
       Hospital Settings from the create page's answers, but only while the
       database has no user yet. After that it reports "already has users" and
       exits.

       Migrations are not its job. The image's cron role runs
       `migrate --seed --force` every time it starts, so this waits until none
       are pending rather than migrating alongside it. The seeders only fill in
       settings that are missing, so the hospital name written here is kept.

       CreateNewUser is the registration page's own action: the first user it
       creates becomes the superadmin and the manager of every department. It
       validates gender and date of birth, but stores them only for patients, so
       the placeholders below never reach the database.

       DEPLOYMENT_ID is what makes Swarm run it again: a completed service whose
       spec has not changed is left alone on the next `stack deploy`.

       Every `$` is doubled. Compose expands `${VAR}` in the stack file itself,
       so an un-doubled variable never reaches the shell or PHP. --}}
  medicalos_setup:
    image: @include('docker.sections.service-image', ['slug' => 'app', 'fallback' => 'ghcr.io/medicalos-pk/core:0.9.2'])
    entrypoint: ["/bin/sh", "-c"]
    command:
      - |
        set -e
        cd /var/www/html
        echo "Waiting for the database and its migrations…"
        tries=0
        until php artisan migrate:status --pending=1 >/dev/null 2>&1; do
          tries=$$((tries+1))
          if [ "$$tries" -ge 200 ]; then
            echo "Migrations still pending after 10 minutes; check the cron container's log."
            exit 1
          fi
          sleep 3
        done
        # The opening tag is printed, not written out: in this template Blade
        # would run it as PHP while rendering the stack file.
        printf '<%s\n' '?php' > /tmp/medicalos-setup.php
        cat >> /tmp/medicalos-setup.php <<'PHP'
        require '/var/www/html/vendor/autoload.php';
        $$app = require '/var/www/html/bootstrap/app.php';
        $$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        if (App\Models\User::query()->nonSystem()->exists()) {
            echo "MedicalOS already has users; leaving them alone.\n";
            exit(0);
        }

        $$password = (string) getenv('MEDICALOS_ADMIN_PASSWORD');
        try {
            $$user = (new App\Actions\Fortify\CreateNewUser)->create([
                'name' => (string) getenv('MEDICALOS_ADMIN_NAME'),
                'email' => getenv('MEDICALOS_ADMIN_EMAIL') ?: null,
                'mobile' => (string) getenv('MEDICALOS_ADMIN_MOBILE'),
                'gender' => 'm',
                'dob' => '1970-01-01',
                'password' => $$password,
                'password_confirmation' => $$password,
            ]);
        } catch (Illuminate\Validation\ValidationException $$e) {
            foreach ($$e->errors() as $$field => $$messages) {
                echo $$field.': '.implode(' ', $$messages)."\n";
            }
            exit(1);
        }

        foreach ([
            'hospital_name' => getenv('MEDICALOS_HOSPITAL_NAME'),
            'hospital_city' => getenv('MEDICALOS_HOSPITAL_CITY'),
            'hospital_country' => getenv('MEDICALOS_HOSPITAL_COUNTRY'),
        ] as $$key => $$value) {
            if (is_string($$value) && trim($$value) !== '') {
                App\Models\HospitalSetting::set($$key, trim($$value));
            }
        }

        echo "Created the administrator {$$user->username}.\n";
        PHP
        su-exec www-data php /tmp/medicalos-setup.php
    environment:
      @include('docker.sections.environment-variables', ['envVariables' => $appEnv, 'defaults' => $laravelEnv + [
        'DEPLOYMENT_ID' => $deployment->id,
        // The answers to prompt.toml. Read only while the database has no user
        // at all, so changing them later does nothing, which is why they are
        // not editable.
        'MEDICALOS_HOSPITAL_NAME' => $prompt['MEDICALOS_HOSPITAL_NAME'] ?? '',
        'MEDICALOS_HOSPITAL_CITY' => $prompt['MEDICALOS_HOSPITAL_CITY'] ?? '',
        'MEDICALOS_HOSPITAL_COUNTRY' => $prompt['MEDICALOS_HOSPITAL_COUNTRY'] ?? '',
        'MEDICALOS_ADMIN_NAME' => $prompt['MEDICALOS_ADMIN_NAME'] ?? '',
        'MEDICALOS_ADMIN_MOBILE' => $prompt['MEDICALOS_ADMIN_MOBILE'] ?? '',
        'MEDICALOS_ADMIN_EMAIL' => $prompt['MEDICALOS_ADMIN_EMAIL'] ?? '',
        'MEDICALOS_ADMIN_PASSWORD' => $prompt['MEDICALOS_ADMIN_PASSWORD'] ?? '',
      ]])
    depends_on:
      - {{ $teamApp->db_host }}
    deploy:
      restart_policy:
        condition: none
      @include('docker.sections.deploy-resources', ['slug' => null] + \App\Utilities\Docker\ResourceProfile::fallbacks('service'))
    networks:
      @include('docker.sections.networks-private')

  {{-- Nginx and PHP-FPM. Replicas share the storage directory (uploads, the
       document store, backups) and keep sessions, cache and queue in Redis, so
       any of them can serve any request. --}}
  app:
    image: @include('docker.sections.service-image', ['slug' => 'app', 'fallback' => 'ghcr.io/medicalos-pk/core:0.9.2'])
    command: ["app"]
    environment:
      @include('docker.sections.environment-variables', ['envVariables' => $appEnv, 'defaults' => $laravelEnv + [
        'DEPLOYMENT_ID' => $deployment->id,
      ]])
    volumes:
      @include('docker.sections.volum-storage', ['internalPath' => '/var/www/html/storage'])
    healthcheck:
      test: ["CMD-SHELL", "curl -fsS -o /dev/null http://127.0.0.1/up || exit 1"]
      interval: 15s
      timeout: 10s
      retries: 10
      start_period: 180s
    networks:
      @include('docker.sections.networks-private')
      @include('docker.sections.networks-public')
    depends_on:
      - {{ $teamApp->db_host }}
      - redis
    deploy:

      restart_policy:
        condition: on-failure

      @include('docker.sections.deploy-replicas', ['slug' => 'app'])

      @include('docker.sections.deploy-resources', ['slug' => 'app'])

      @include('docker.sections.deploy-domain-labels', ['d' => $mappedDomains['app'] ?? [], 's' => 'app'])

  {{-- Migrates and seeds on start, sends the usage report, then runs the
       scheduler (daily backups, the 03:00 usage report, reminders). Exactly
       one: two schedulers would run every job twice. --}}
  cron:
    image: @include('docker.sections.service-image', ['slug' => 'cron', 'fallback' => 'ghcr.io/medicalos-pk/core:0.9.2'])
    command: ["cron"]
    environment:
      @include('docker.sections.environment-variables', ['envVariables' => ($envVariables['cron'] ?? []) + $appEnv, 'defaults' => $laravelEnv + [
        'DEPLOYMENT_ID' => $deployment->id,
      ]])
    volumes:
      @include('docker.sections.volum-storage', ['internalPath' => '/var/www/html/storage'])
    networks:
      @include('docker.sections.networks-private')
    depends_on:
      - {{ $teamApp->db_host }}
      - redis
    deploy:
      restart_policy:
        condition: on-failure
      replicas: 1
      @include('docker.sections.deploy-resources', ['slug' => 'cron'])

  queue:
    image: @include('docker.sections.service-image', ['slug' => 'queue', 'fallback' => 'ghcr.io/medicalos-pk/core:0.9.2'])
    command: ["queue"]
    environment:
      @include('docker.sections.environment-variables', ['envVariables' => ($envVariables['queue'] ?? []) + $appEnv, 'defaults' => $laravelEnv + [
        'DEPLOYMENT_ID' => $deployment->id,
      ]])
    volumes:
      @include('docker.sections.volum-storage', ['internalPath' => '/var/www/html/storage'])
    networks:
      @include('docker.sections.networks-private')
    depends_on:
      - {{ $teamApp->db_host }}
      - redis
    deploy:

      restart_policy:
        condition: on-failure

      @include('docker.sections.deploy-replicas', ['slug' => 'queue'])

      @include('docker.sections.deploy-resources', ['slug' => 'queue'])

  @include('docker.sections.service-cache')

  @include('docker.sections.service-database')

@include('docker.sections.service-cloudflare-ssh')
@include('docker.sections.service-dbsync')
@include('docker.sections.service-mediasync')

@include('docker.sections.network-registory')
