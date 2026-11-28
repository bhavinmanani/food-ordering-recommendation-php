-- Removes the synthetic demo customers and orders created by 003_demo_orders.sql.
-- Real customers and orders are not touched (demo rows are identified by order_ref 'DEMO-%' and username 'demo\_%').
START TRANSACTION;
DELETE FROM `users_orders` WHERE `order_ref` LIKE 'DEMO-%';
DELETE FROM `users` WHERE `username` LIKE 'demo\_%' AND `password` = 'DEMO-NO-LOGIN';
COMMIT;
