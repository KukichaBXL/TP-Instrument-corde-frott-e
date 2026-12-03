#!/bin/sh
# Accorde à l'utilisateur applicatif les droits sur la base de test (app_test, et app_test% pour ParaTest).
# Exécuté automatiquement par l'image MariaDB uniquement sur un volume vide (/docker-entrypoint-initdb.d/).
# Sur un volume existant, l'appliquer à la main (idempotent) :
#   docker compose exec database sh /docker-entrypoint-initdb.d/init-test-db.sh
set -eu

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}\_test%\`.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
