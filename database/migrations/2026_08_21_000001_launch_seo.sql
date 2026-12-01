-- Everything the public site needs before it can be launched: the SEO head, the
-- analytics that the cookie banner gates, and the spam guard on the public forms.
--
-- All of it lives in `settings` so the shop can change it without touching a file, and
-- INSERT IGNORE means this runs safely over a site that already has some of it.

INSERT IGNORE INTO `settings` (`group_key`,`setting_key`,`setting_value`,`is_encrypted`) VALUES
  -- What goes in the <head> of every public page.
  ('seo','site_lang','gu',0),
  ('seo','site_locale','gu_IN',0),
  ('seo','seo_title_suffix','',0),
  ('seo','seo_default_description','',0),
  ('seo','seo_keywords','',0),
  ('seo','business_og_image','',0),
  ('seo','seo_indexable','1',0),
  ('seo','seo_canonical_host','',0),

  -- Google Analytics 4 and Search Console. The GA4 tag is printed only after the
  -- visitor accepts the banner — see App\Core\Analytics.
  ('seo','ga4_measurement_id','',0),
  ('seo','search_console_token','',0),
  ('seo','cookie_banner_enabled','1',0),

  -- The shop's own details, used in the LocalBusiness schema and on the legal pages.
  ('seo','business_latitude','',0),
  ('seo','business_longitude','',0),
  ('seo','business_hours','Mo-Sa 09:00-20:00',0),
  ('seo','business_price_range','₹₹',0),
  ('seo','social_facebook','',0),
  ('seo','social_instagram','',0),

  -- Spam protection on the public forms. 'none' until a key is entered, so a shop
  -- that never configures it is not locked out of its own checkout.
  ('security','captcha_provider','none',0),
  ('security','captcha_site_key','',0),
  ('security','captcha_secret_key','',1),
  ('security','form_min_seconds','2',0);
