<?php
/** Shared by the authenticated print view and isolated document checks. */
$drRequirements=json_decode($selected['requirements'],true)??[];
$drText=static fn(string $key)=>e((string)($drRequirements[$key]??'')?:'Not specified');
$drPrepared=new DateTimeImmutable($selected['created_at']);
$drPrepared=$drPrepared->setTimezone(new DateTimeZone(company_timezone()));
$drNeeded=!empty($drRequirements['needed_by'])?DateTimeImmutable::createFromFormat('!Y-m-d',$drRequirements['needed_by']):false;
$drSelectedDocuments=$drRequirements['documents']??[];
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(driver_request_reference($selected)) ?> — Driver Request Form</title>
<link rel="stylesheet" href="<?= BASE_URL ?>/css/driver-request-document.css?v=<?= filemtime(ROOT_PATH.'/css/driver-request-document.css') ?>">
</head><body>
<nav class="document-toolbar" aria-label="Document actions"><a href="<?= BASE_URL ?>/modules/driver-trip-performance/driver-requests.php?id=<?= (int)$selected['id'] ?>">Back to Request</a><span>A4 document · Print or choose Save as PDF</span><button type="button" onclick="window.print()">Print / Save PDF</button></nav>
<main class="request-document">
 <header class="document-header"><div class="document-brand"><img src="<?= e(company_logo()) ?>" alt="<?= e(company_name()) ?> logo"><div><strong><?= e(company_name()) ?></strong><span>Fleet &amp; Transportation Management</span></div></div><div class="document-reference"><strong><?= e(driver_request_reference($selected)) ?></strong><span>Prepared: <?= e($drPrepared->format('F d, Y')) ?></span><span class="document-status"><?= e($selected['status']) ?></span></div></header>
 <div class="document-title"><h1>DRIVER REQUEST FORM</h1><p>Staffing requirements for HR 1 review</p></div>
 <div class="document-routing"><div><strong>To:</strong> HR 1</div><div><strong>From:</strong> Fleet &amp; Transportation Management</div></div>
 <section><h2><span>01</span> REQUEST DETAILS</h2><table class="document-table"><tbody>
 <tr><th scope="row">Drivers requested</th><td><?= $drText('driver_count') ?></td></tr>
 <tr><th scope="row">Needed by</th><td><?= $drNeeded?e($drNeeded->format('F d, Y')):'Not specified' ?></td></tr>
 <tr><th scope="row">Assignment type</th><td><?= $drText('assignment_type') ?></td></tr>
 <tr><th scope="row">Priority</th><td><?= $drText('priority') ?></td></tr>
 <tr><th scope="row">Reason</th><td><?= $drText('reason') ?></td></tr>
 </tbody></table></section>
 <section><h2><span>02</span> DRIVER QUALIFICATIONS</h2><table class="document-table"><tbody>
 <?php foreach(['vehicle_type'=>'Vehicle type','experience'=>'Experience','license_requirements'=>'License requirements','preferred_skills'=>'Preferred skills'] as $key=>$label): ?><tr><th scope="row"><?= e($label) ?></th><td><?= $drText($key) ?></td></tr><?php endforeach; ?>
 </tbody></table></section>
 <section><h2><span>03</span> REQUIRED DOCUMENTS</h2><p class="section-description">Please provide the selected documents with the endorsed driver.</p><div class="document-checklist">
 <?php foreach(driver_request_documents() as $document): $checked=in_array($document,$drSelectedDocuments,true); ?><div class="document-check"><span class="document-checkbox <?= $checked?'is-checked':'' ?>" aria-label="<?= $checked?'Required':'Not selected' ?>"><?= $checked?'✓':'' ?></span><span><?= e($document) ?></span></div><?php endforeach; ?>
 </div><div class="document-additional"><strong>Additional requirements:</strong> <?= e(($drRequirements['other_documents']??'')?:'None specified.') ?></div></section>
 <section class="document-signatures"><h2><span>04</span> REQUEST PREPARATION &amp; HR ACKNOWLEDGMENT</h2><div class="signature-grid">
 <div class="signature-cell"><h3>Prepared by</h3><p><strong><?= e($selected['requester_name']) ?></strong><br>Fleet &amp; Transportation Management</p><div class="signature-line">Signature / Date</div></div>
 <div class="signature-cell"><h3>Received by — HR 1</h3><div class="blank-name">Name / Designation</div><div class="signature-line">Signature / Date</div></div>
 </div><p class="document-receipt-note">HR acknowledgment confirms receipt only. Driver endorsement and assignment remain subject to review.</p></section>
 <footer class="document-footer"><strong><?= e(company_name()) ?> · Driver Staffing Request</strong><span><?= $selected['status']==='Draft'?'Draft — for preparation only. ':'' ?><?= $selected['status']==='Manually Submitted'?'Manual handoff recorded.':'Manual submission required.' ?> No electronic submission to HR 1.</span></footer>
</main></body></html>
