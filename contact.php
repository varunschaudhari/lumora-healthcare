<?php
/**
 * Lumora Healthcare: contact form handler.
 *
 * Receives the form on contact.html, validates it, and emails it to the team.
 * Success  -> thank-you.html
 * Problems -> contact.html?status=invalid|error
 *
 * Requires PHP 7.4+ with mail() enabled (standard on cPanel-style hosting).
 */

declare(strict_types=1);

// Where enquiries are delivered.
const LUMORA_TO = 'info@lumora-healthcare.com';

// Copies of every enquiry (the co-founders). Use [] to send to LUMORA_TO only.
const LUMORA_CC = [
    'bhatiasince042625@gmail.com',
    'sramaiyya29@gmail.com',
];

// Sender address. Use an address on the website's own domain so messages are
// not flagged as spoofed (create it on your host, or make sure SPF allows it).
const LUMORA_FROM = 'no-reply@lumora-healthcare.com';
const LUMORA_FROM_NAME = 'Lumora Healthcare Website';

const SPECIALTIES = [
    'behavioral-health' => 'Behavioral health',
    'dental'            => 'Dental',
    'other'             => 'Other / multi-specialty',
];

const SERVICES = [
    'full-cycle'      => 'Full-cycle RCM',
    'verification'    => 'Insurance verification',
    'authorizations'  => 'Prior authorization tracking',
    'credentialing'   => 'Credentialing & enrollment',
    'claims'          => 'Coding & claims',
    'denials'         => 'Denials & appeals',
    'ar-follow-up'    => 'AR follow-up',
    'payment-posting' => 'Payment posting',
    'patient-billing' => 'Patient billing & statements',
    'reporting'       => 'Reporting & insights',
    'equipment'       => 'Dental equipment',
    'not-sure'        => 'Not sure yet',
];

function redirect_to(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit;
}

/** Read a POST field as a trimmed string, cut to a maximum length. */
function field(string $key, int $max, bool $multiline = false): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = trim($value);
    if (!$multiline) {
        // Single-line fields must never carry line breaks (header injection).
        $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? '';
    } else {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
    }
    // Strip other control characters.
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('contact.html');
}

// Honeypot: real visitors never see or fill this field. Pretend success for bots.
if (field('website', 200) !== '') {
    redirect_to('thank-you.html');
}

$name      = field('name', 100);
$practice  = field('practice', 150);
$email     = field('email', 150);
$phone     = field('phone', 40);
$specialty = field('specialty', 40);
$service   = field('service', 40);
$message   = field('message', 5000, true);

$emailValid = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

if (
    $name === '' || $practice === '' || $message === '' || !$emailValid
    || !isset(SPECIALTIES[$specialty]) || !isset(SERVICES[$service])
) {
    redirect_to('contact.html?status=invalid#contact-form');
}

$subject = 'New enquiry: ' . $practice . ' (' . SPECIALTIES[$specialty] . ')';
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

$body = implode("\n", [
    'New enquiry from lumora-healthcare.com',
    '',
    'Name:       ' . $name,
    'Practice:   ' . $practice,
    'Email:      ' . $email,
    'Phone:      ' . ($phone !== '' ? $phone : '(not given)'),
    'Specialty:  ' . SPECIALTIES[$specialty],
    'Needs help: ' . SERVICES[$service],
    '',
    'Message:',
    $message,
    '',
    '---',
    'Sent ' . gmdate('Y-m-d H:i') . ' UTC. Reply to this email to answer the sender directly.',
]);

$headerLines = [
    'From: ' . LUMORA_FROM_NAME . ' <' . LUMORA_FROM . '>',
    'Reply-To: ' . $email,
];
if (LUMORA_CC) {
    $headerLines[] = 'Cc: ' . implode(', ', LUMORA_CC);
}
$headers = implode("\r\n", array_merge($headerLines, [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
]));

// Try with an explicit envelope sender first; some hosts reject -f, so fall back.
$sent = @mail(LUMORA_TO, $encodedSubject, $body, $headers, '-f' . LUMORA_FROM);
if (!$sent) {
    $sent = @mail(LUMORA_TO, $encodedSubject, $body, $headers);
}

redirect_to($sent ? 'thank-you.html' : 'contact.html?status=error#contact-form');
