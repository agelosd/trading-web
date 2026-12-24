#!/bin/bash
# Creates the dashboard's login to the engine's database (trade-dashboard-role.sql), which may only read. Its password is
# drawn by lot and written into .env, so nobody has to think of one or to see it.
#
# Run it once as root, for example from Windows:
#
#   wsl -d Ubuntu-24.04 -u root --cd <folder of the dashboard> --exec bash database/create-trade-login.sh
#
# Safe to run again: the login then gets a new password, and the rights for new tables.
set -euo pipefail

cd "$(dirname "$0")/.."
if [ "$(id -u)" != 0 ]; then echo "NOT DONE. Please run it as root."; exit 1; fi
if [ ! -f .env ]; then echo "NOT DONE. There is no file .env in $PWD."; exit 1; fi

administrator() { (cd / && runuser -u postgres -- psql --quiet --no-psqlrc --set=ON_ERROR_STOP=1 --dbname=trade "$@"); }

owner=$(stat -c %U .env)
password=$(openssl rand -hex 24)
administrator --set=owner="$owner" < database/trade-dashboard-role.sql
administrator <<< "ALTER ROLE trade_dashboard PASSWORD '$password';"

# The new file takes the place of the old one in one step, with the same owner and rights.
new=$(mktemp .env.XXXXXX)
trap 'rm -f "$new"' EXIT
chown --reference=.env "$new"
chmod --reference=.env "$new"
PASSWORD=$password awk '
    /^TRADE_DB_PASSWORD=/ { if (!found) print "TRADE_DB_PASSWORD=" ENVIRON["PASSWORD"]; found = 1; next }
    { print }
    END { if (!found) print "TRADE_DB_PASSWORD=" ENVIRON["PASSWORD"] }
' .env > "$new"
mv "$new" .env

if ! PGPASSWORD=$password psql --quiet --no-psqlrc --host=127.0.0.1 --username=trade_dashboard --dbname=trade --command='SELECT 1 FROM trading.fills LIMIT 1' > /dev/null; then echo "NOT DONE. The login exists, but it cannot read the database (see above)."; exit 1; fi
echo "Done. The dashboard can read the engine's database now. If it is running, please start it again."
