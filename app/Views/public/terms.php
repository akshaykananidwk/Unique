<?php $updated = 'December 2026'; ?>
<div class="container py-4" style="max-width:52rem">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="<?= e(base_url()) ?>">Home</a></li>
      <li class="breadcrumb-item active" aria-current="page">Terms &amp; Conditions</li>
    </ol>
  </nav>

  <h1 class="h3 mb-1">Terms &amp; Conditions</h1>
  <p class="text-muted small">Last updated <?= e($updated) ?></p>

  <p class="lead fs-6">
    These are the terms <strong><?= e($shop['name']) ?></strong> works to. Placing an order
    on this website, on WhatsApp or at the counter means you accept them.
  </p>

  <h2 class="h5 mt-4">1. Quotations and prices</h2>
  <p>
    A rate shown on this site is for the size, material and quantity shown with it. Printing
    is priced by area or by piece, so changing the size, the material, the lamination or the
    quantity changes the price. A quotation holds for <strong>seven days</strong>; after that
    we may re-quote, because paper, vinyl and ink rates move. GST is added at the rate in
    force on the day of invoice.
  </p>

  <h2 class="h5 mt-4">2. Artwork and approval</h2>
  <p>
    Send artwork in print-ready form — correct size, 300 DPI for small work or 150 DPI for
    large format, in CMYK, with fonts outlined. If you ask us to design or correct the file,
    that is charged separately and quoted first.
  </p>
  <p>
    Before we print, we send you a proof. <strong>Nothing goes on the machine until you
    approve that proof.</strong> Once you approve it, the spelling, the numbers, the phone
    number, the sizes and the colours on it are what we print. A mistake you approved cannot
    be reprinted free — but tell us, and we will quote the reprint at our cost rate.
  </p>

  <h2 class="h5 mt-4">3. Colour</h2>
  <p>
    A screen glows and paper does not, so a printed colour is never an exact match for what
    you saw on your phone. Between two print runs on different days, or on different
    material, a small variation is normal and is not a defect. If a colour must be exact —
    a company logo, a brand shade — tell us before we print and we will match against a
    physical sample or a Pantone reference.
  </p>

  <h2 class="h5 mt-4">4. Payment</h2>
  <ul>
    <li>An advance is usually taken when the order is confirmed; the balance is due before
      delivery or collection.</li>
    <li>Goods remain ours until they are paid for in full.</li>
    <li>On an approved credit account, payment is due within the days agreed on the invoice.</li>
    <li>Cheque, UPI and bank transfer are accepted. Payment counts as received when it is
      credited to our account, not when it is sent.</li>
  </ul>

  <h2 class="h5 mt-4">5. Quantity</h2>
  <p>
    On a large run, the finished quantity can come out slightly over or under what was
    ordered — the printing trade allows this. You are billed for what is delivered. On small
    runs we deliver the exact count.
  </p>

  <h2 class="h5 mt-4">6. Delivery and collection</h2>
  <p>
    A delivery date given when the order is taken is our honest estimate, counted from the
    day you approve the proof — not from the day you enquire. We are not liable for delay
    caused by something outside our control: a power cut, a machine breakdown, a material
    shortage, a transport strike, a bandh or a natural event. Finished work not collected
    within <strong>thirty days</strong> may be charged storage, and after
    <strong>ninety days</strong> may be disposed of.
  </p>

  <h2 class="h5 mt-4">7. Changes and cancellation</h2>
  <p>
    Before the proof is approved, a change is usually free. After approval, the job is in
    production: a change means a fresh plate or a fresh setup, and the work already done is
    chargeable. A cancellation after production has begun is charged for the material
    consumed and the machine time used. Printed work carrying your own name, design or
    matter cannot be returned, since it cannot be sold to anyone else.
  </p>

  <h2 class="h5 mt-4">8. If something is wrong</h2>
  <p>
    Check the goods when you receive them and tell us within <strong>seven days</strong>.
    Where the fault is ours — wrong material, poor registration, a colour we agreed to match
    and did not — we will reprint the affected quantity free, or refund it. Our liability is
    limited to the value of that job. We are not liable for loss of profit, a missed event,
    or any indirect loss.
  </p>

  <h2 class="h5 mt-4">9. What you are responsible for</h2>
  <p>
    You confirm that you own the artwork you send us, or have the right to print it. We do
    not check trademarks or copyright, and we cannot be held responsible for an infringement
    in matter you supplied. We may refuse any job that is unlawful, obscene, or likely to
    incite hatred.
  </p>

  <h2 class="h5 mt-4">10. Your files</h2>
  <p>
    We keep your artwork for two years so a repeat order does not need the file again, and we
    treat it as confidential. We do not use your work as a sample or put it on display
    without asking you first. Keep your own copy of every file: we are not a backup service.
  </p>

  <h2 class="h5 mt-4">11. Messages</h2>
  <p>
    Giving us your mobile number means we may message you on WhatsApp about your own orders —
    the proof, the status, the bill. Reply <strong>STOP</strong> at any time and we will stop.
  </p>

  <h2 class="h5 mt-4">12. Law</h2>
  <p>
    These terms are governed by Indian law. A dispute goes to the courts having jurisdiction
    where our shop is situated.
  </p>

  <h2 class="h5 mt-4">13. Changes to these terms</h2>
  <p>
    We may revise this page. The terms that apply to your order are the ones published on the
    day the order was confirmed.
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
