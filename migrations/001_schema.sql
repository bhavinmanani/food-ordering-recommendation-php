-- 001_schema.sql
-- Adds the columns the product catalogue and the recommendation engine need.
-- Run ONCE on a database that was created from online_rest.sql.
-- Written for MariaDB (the database that ships with XAMPP). It is safe to run twice.
--
--   mysql -u root online_rest < migrations/001_schema.sql
--
-- What changes
--   dishes        + description, dish_category, is_veg           (product information)
--   users_orders  + d_id       which dish the line is for         (before: only the title text)
--                 + order_ref  groups the lines of one checkout   (before: no way to tell)
--
-- Why: "customers who ordered X also ordered Y" needs to know which dishes were bought in the
-- same order, and needs a reliable dish id instead of a title string.

ALTER TABLE `dishes`
  ADD COLUMN IF NOT EXISTS `description`   TEXT        NULL                  AFTER `slogan`,
  ADD COLUMN IF NOT EXISTS `dish_category` VARCHAR(40) NOT NULL DEFAULT 'Main Course' AFTER `description`,
  ADD COLUMN IF NOT EXISTS `is_veg`        TINYINT(1)  NOT NULL DEFAULT 1    AFTER `dish_category`;

ALTER TABLE `dishes`
  ADD INDEX IF NOT EXISTS `idx_dishes_rs` (`rs_id`);

ALTER TABLE `users_orders`
  ADD COLUMN IF NOT EXISTS `d_id`      INT(222)    NULL AFTER `u_id`,
  ADD COLUMN IF NOT EXISTS `order_ref` VARCHAR(32) NULL AFTER `d_id`;

ALTER TABLE `users_orders`
  ADD INDEX IF NOT EXISTS `idx_uo_dish` (`d_id`),
  ADD INDEX IF NOT EXISTS `idx_uo_ref`  (`order_ref`),
  ADD INDEX IF NOT EXISTS `idx_uo_user` (`u_id`);

-- Back-fill rows that were created before this migration.
-- NOTE: users_orders.date is "ON UPDATE CURRENT_TIMESTAMP", so every UPDATE below sets
-- `date` = `date` explicitly; otherwise the migration would overwrite the original order dates.

-- 1. match old order lines to dishes by title
UPDATE `users_orders` uo
  JOIN `dishes` d ON d.`title` = uo.`title`
   SET uo.`d_id` = d.`d_id`, uo.`date` = uo.`date`
 WHERE uo.`d_id` IS NULL;

-- 2. old lines had no order id: treat lines of the same customer in the same second as one order
UPDATE `users_orders`
   SET `order_ref` = CONCAT('LEGACY-', `u_id`, '-', UNIX_TIMESTAMP(`date`)), `date` = `date`
 WHERE `order_ref` IS NULL;
