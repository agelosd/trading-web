-- The dashboard's login to the engine's database "trade" (connection "trade" in config/database.php). It may read the
-- schemas trading (the engine) and strategy (the weekly program), and nothing else; every transaction it starts is
-- read-only.
--
-- create-trade-login.sh runs this file and gives the login a password. By hand, as the database administrator, naming
-- the role that owns the tables (your Ubuntu user):
--
--   sudo -u postgres psql -d trade -v owner=angelo < database/trade-dashboard-role.sql
--   sudo -u postgres psql -c '\password trade_dashboard'      -- type the password; it is not saved in any history
--
-- then put the same password into .env as TRADE_DB_PASSWORD. Safe to run again.

SELECT 'CREATE ROLE trade_dashboard LOGIN'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'trade_dashboard') \gexec

ALTER ROLE trade_dashboard SET default_transaction_read_only = on;

GRANT CONNECT ON DATABASE trade TO trade_dashboard;
GRANT USAGE ON SCHEMA trading TO trade_dashboard;
GRANT SELECT ON ALL TABLES IN SCHEMA trading TO trade_dashboard;

-- Tables the engine adds later (new migrations) are readable too.
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA trading GRANT SELECT ON TABLES TO trade_dashboard;

-- The weekly program creates its schema when it is started for the first time, and then gives these rights itself. Here
-- they are for a schema that is older than the login.
SELECT 'GRANT USAGE ON SCHEMA strategy TO trade_dashboard' WHERE to_regnamespace('strategy') IS NOT NULL \gexec
SELECT 'GRANT SELECT ON ALL TABLES IN SCHEMA strategy TO trade_dashboard' WHERE to_regnamespace('strategy') IS NOT NULL \gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA strategy GRANT SELECT ON TABLES TO trade_dashboard', :'owner') WHERE to_regnamespace('strategy') IS NOT NULL \gexec
