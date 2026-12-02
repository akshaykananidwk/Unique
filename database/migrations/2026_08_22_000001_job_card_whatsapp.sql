-- The job card, as a WhatsApp message.
--
-- The printed job card is the one piece of paper that says exactly what was agreed: the
-- sizes, the rates, what each line comes to, what was paid and what is left. Until now the
-- customer only ever saw it if they were standing at the counter — the confirmation message
-- they got listed item names and a total and nothing else, which is not enough to check
-- anything against. Every argument at delivery about "I said 4 by 6, not 3 by 5" comes from
-- that gap.
--
-- This template is that card in words, sent on demand from the order. It is a template
-- rather than fixed text so the shop can change the wording, the order of it, or drop the
-- parts they do not want.
--
-- {items_detail} is new: each line with its size, rate, specification and amount, as
-- against {items_list} which is only a name and a count.

INSERT IGNORE INTO `whatsapp_templates`
  (`code`,`event_key`,`title`,`body`,`recipient`,`is_active`,`delay_minutes`) VALUES
('job_card_customer','order.job_card','Job card to customer',
'*{business_name}*\n_Job Card_\n\n*{job_no}*  ·  {order_date}\n\n*{customer_name}*\n{customer_phone}\n\n━━━━━━━━━━━━━━━\n{items_detail}\n━━━━━━━━━━━━━━━\n\nSubtotal: ₹{subtotal}\nTOTAL: *₹{total}*\nPaid: ₹{paid}\nBalance: *₹{balance}*\n\nDelivery: {delivery_type}\nExpected: {due_date}\n\nPlease check the sizes and rates above and tell us if anything is wrong, before we print.\n\nTrack your order:\n{tracking_link}\n\n{branch_name} | {branch_phone}',
'customer',1,0);
