
#!/bin/sh

set -e

# Menyiapkan direktori Laravel
mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Menjalankan perintah utama container
exec "$@"
