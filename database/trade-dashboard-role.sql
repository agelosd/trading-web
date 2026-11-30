-- The dashboard's read-only login to the engine's database "trade" (connection "trade" in config/database.php).
-- It may read the schemas trading and market, and nothing else; every transaction it starts is read-only.
--
-- Run once, as the database administrator, naming the role that owns the engine's tables (your Ubuntu user):
--
--   sudo -u postgres psql -d trade -v owner=angelo < database/trade-dashboard-role.sql
--   sudo -u postgres psql -c '\password trade_dashboard'      -- type the password; it is not saved in any history
--
-- then put the same password into .env as TRADE_DB_PASSWORD. Safe to run again.

SELECT 'CREATE ROLE trade_dashboard LOGIN'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'trade_dashboard') \gexec

ALTER ROLE trade_dashboard SET default_transaction_read_only = on;

GRANT CONNECT ON DATABASE trade TO trade_dashboard;
GRANT USAGE ON SCHEMA trading, market TO trade_dashboard;
GRANT SELECT ON ALL TABLES IN SCHEMA trading, market TO trade_dashboard;

-- Tables the engine adds later (new migrations) are readable too.
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA trading, market GRANT SELECT ON TABLES TO trade_dashboard;
