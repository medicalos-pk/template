version: '3.8'

services:

  {{-- One shot: prepares the swarm's storage directory for MedicalOS (uploads,
       the document store, PDFs, backups, error reports waiting to be sent)
       and exits. It is not restarted.

       It touches no database. Migrations run when the update stack's cron
       container starts, and the first administrator is the update stack's
       medicalos_setup, so both happen on every deploy, not only the first.

       The image's own entrypoint is bypassed: this only makes directories.
       www-data is uid 82 in the Alpine image, and it is who PHP-FPM, the queue
       worker and the scheduler run as. --}}
  medicalos_init:
    image: @include('docker.sections.service-image', ['slug' => 'app', 'fallback' => 'ghcr.io/medicalos-pk/core:0.9.2'])
    entrypoint: ["/bin/sh", "-c"]
    command:
      - |
        set -e
        mkdir -p /storage/app/public /storage/app/pdf-tmp /storage/app/private/dms-tmp /storage/framework/cache/data /storage/framework/sessions /storage/framework/views /storage/framework/sentry /storage/logs
        chown -R 82:82 /storage
        chmod -R 775 /storage
        echo "Storage ready."
    volumes:
      @include('docker.sections.volum-storage', ['internalPath' => '/storage'])
    deploy:
      restart_policy:
        condition: none
      placement:
        constraints: [node.role == manager]
      @include('docker.sections.deploy-resources', ['slug' => null] + \App\Utilities\Docker\ResourceProfile::fallbacks('service'))
    networks:
      @include('docker.sections.networks-private')

  @include('docker.sections.service-database')

@include('docker.sections.service-cloudflare-ssh')
@include('docker.sections.service-dbsync')
@include('docker.sections.service-mediasync')

@include('docker.sections.network-registory')
