-- A deleted order should not keep holding its job number.
--
-- `job_no` is unique across the whole table, and a soft delete only sets `deleted_at` — so
-- the number stayed locked for ever. Typing 2185 again, after the order numbered 2185 had
-- been deleted, was refused: "already used by another order (a deleted one — its number is
-- still reserved)". For a shop that writes its own numbers on the slip, that is nonsense.
--
-- From now on a delete releases the number (see OrderService::releaseJobNo). This frees the
-- ones already locked by orders deleted before today. The original stays readable in the
-- suffixed form and in the activity log, so the trail is not lost.
UPDATE `orders`
   SET `job_no` = CONCAT(LEFT(`job_no`, 28), '~del', `id`)
 WHERE `deleted_at` IS NOT NULL
   AND `job_no` NOT LIKE '%~del%';
