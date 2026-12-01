<?php $updated = 'December 2026'; ?>
<div class="container py-4" style="max-width:52rem">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="<?= e(base_url()) ?>">Home</a></li>
      <li class="breadcrumb-item active" aria-current="page">Privacy Policy</li>
    </ol>
  </nav>

  <h1 class="h3 mb-1">Privacy Policy</h1>
  <p class="text-muted small">Last updated <?= e($updated) ?></p>

  <p class="lead fs-6">
    This page explains what <strong><?= e($shop['name']) ?></strong> collects when you order
    a job or track one, why it is kept, how long it stays, and how to have it removed.
    In plain terms: we keep what a print shop needs to do your work and bill you for it,
    and nothing beyond that.
  </p>

  <h2 class="h5 mt-4">What we collect</h2>
  <ul>
    <li><strong>Your name and mobile number.</strong> Needed to take an order, send the proof
      and tell you when the job is ready.</li>
    <li><strong>Your address and GSTIN</strong>, when you give them — for delivery and for a
      GST invoice.</li>
    <li><strong>The artwork and files you send us</strong>, and the details of the job.</li>
    <li><strong>Your order and payment history</strong> with this shop, including what is
      still outstanding.</li>
    <li><strong>WhatsApp messages</strong> you send to our business number, so a conversation
      about a job is not lost.</li>
    <li><strong>Page visits</strong>, through Google Analytics — but only if you agreed to it
      in the cookie banner. See “Cookies” below.</li>
  </ul>

  <h2 class="h5 mt-4">What we do not do</h2>
  <ul>
    <li>We do not sell, rent or trade your details to anybody.</li>
    <li>We do not send marketing messages to a number that asked us to stop. Reply
      <strong>STOP</strong> on WhatsApp and that number is removed from every list.</li>
    <li>We do not ask for, store or see your card number, UPI PIN or bank password.</li>
  </ul>

  <h2 class="h5 mt-4">Who else sees it</h2>
  <p>Only where the work cannot be done otherwise:</p>
  <ul>
    <li><strong>WhatsApp (Meta)</strong> — when we message you about a job, that message
      passes through WhatsApp.</li>
    <li><strong>Our hosting provider</strong> — the website and its database sit on their
      servers.</li>
    <li><strong>Google Analytics</strong> — page visits, and only with your agreement.</li>
    <li><strong>A court or a government department</strong>, where the law requires it.</li>
  </ul>

  <h2 class="h5 mt-4">How long we keep it</h2>
  <p>
    Order and billing records are kept for <strong>eight years</strong>, which is what Indian
    tax law expects of a business. Artwork files are kept for <strong>two years</strong> so a
    repeat order does not need the file again. Analytics data expires on Google's own
    schedule, at most fourteen months. Ask us to delete something earlier and we will,
    unless a tax record has to stay.
  </p>

  <h2 class="h5 mt-4">Cookies</h2>
  <p>
    The site sets a session cookie so your cart and your login work — that one is
    necessary and cannot be turned off. Google Analytics cookies are
    <strong>not</strong> set unless you press Accept on the banner. Press Decline and the
    analytics script is never loaded at all; your choice is remembered for a year in a
    small cookie of its own.
  </p>

  <h2 class="h5 mt-4">Your rights</h2>
  <p>
    You can ask us to show you what we hold about you, correct it, delete it, or stop
    messaging you. Ask on WhatsApp or by phone, and we will do it within thirty days.
    If you are unhappy with how we answered, you may complain to the Data Protection
    Board of India.
  </p>

  <h2 class="h5 mt-4">Children</h2>
  <p>This site is for business customers and is not meant for anyone under 18.</p>

  <h2 class="h5 mt-4">Changes to this page</h2>
  <p>
    If this policy changes, the date at the top changes with it. Material changes will be
    told to regular customers on WhatsApp.
  </p>

  <h2 class="h5 mt-4">How to reach us</h2>
  <address class="mb-0">
    <strong><?= e($shop['name']) ?></strong><br>
    <?php if ($shop['address'] !== ''): ?><?= e($shop['address']) ?><br><?php endif; ?>
    <?php if ($shop['phone'] !== ''): ?>Phone: <?= e($shop['phone']) ?><br><?php endif; ?>
    <?php if ($shop['email'] !== ''): ?>Email: <?= e($shop['email']) ?><br><?php endif; ?>
    <?php if ($shop['gstin'] !== ''): ?>GSTIN: <?= e($shop['gstin']) ?><?php endif; ?>
  </address>
</div>
