-- A catch-all category: "Other".
--
-- Work turns up that fits nothing on the list — a one-off repair, labour on its own, a
-- material the shop has never stocked before. Without somewhere to put it, the counter
-- either picks the nearest wrong category, which quietly spoils every report that groups
-- by category, or cannot take the order at all.
--
-- calc_mode 'mixed' on purpose: 'mixed' is the one mode that lets each line decide for
-- itself whether it is per piece or by the square foot, which is exactly what an unknown
-- job needs. sort_order 999 keeps it at the bottom of the list, where a catch-all belongs.
--
-- show_on_public = 0: it is a counter convenience, not something to advertise.

INSERT INTO `categories`
  (`name`,`slug`,`icon`,`description`,`calc_mode`,`requires_design`,`sort_order`,`is_active`,`show_on_public`,`created_at`,`updated_at`)
SELECT 'Other', 'other', 'three-dots', 'Anything that does not fit the other categories — type the item name yourself.',
       'mixed', 1, 999, 1, 0, NOW(), NOW()
 WHERE NOT EXISTS (SELECT 1 FROM `categories` WHERE `slug` = 'other');

-- A 'mixed' category with no components of its own cannot actually mix: with nothing to
-- pick, every line falls back to per-piece and there is no way to reach a square-foot
-- sum at all. So give it the two ways a print job is ever charged, and let the counter
-- say which this one is.
INSERT INTO `category_components` (`category_id`,`name`,`calc_mode`,`unit`,`sort_order`,`is_active`)
SELECT c.id, v.name, v.calc_mode, v.unit, v.sort_order, 1
  FROM `categories` c
  JOIN (
        SELECT 'By the piece'       AS name, 'simple' AS calc_mode, 'pcs'  AS unit, 1 AS sort_order
  UNION SELECT 'By square foot (ft)',             'sqft',                 'sq.ft',      2
  UNION SELECT 'By square foot (inch)',           'inch',                 'sq.ft',      3
  ) v
 WHERE c.slug = 'other'
   AND NOT EXISTS (
        SELECT 1 FROM `category_components` cc
         WHERE cc.category_id = c.id AND cc.name = v.name
   );
