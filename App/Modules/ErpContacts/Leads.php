<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\Models\SettingModel;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * Turns messages from the website into leads. Which forms do so is chosen under
 * Contacts > Lead sources; by default none does.
 */
final class Leads
{
    public const SETTING = 'erp_lead_sources';

    /** @return array{contact: bool, forms: list<string>} */
    public static function sources(): array
    {
        $value = (new SettingModel())->getValue(self::SETTING);
        $value = is_string($value) ? json_decode($value, true) : $value;

        return ['contact' => !empty($value['contact']), 'forms' => array_values((array) ($value['forms'] ?? []))];
    }

    /** Listener of "contact.submitted". */
    public static function fromContactForm(array $payload): void
    {
        if (self::sources()['contact']) {
            self::add(['name' => $payload['name'], 'email' => $payload['email']], 'contact', $payload['subject'] ?: 'Message from the contact form', (string) $payload['message']);
        }
    }

    /** Listener of "form.submitted". */
    public static function fromForm(array $payload): void
    {
        if (!in_array($payload['form_id'], self::sources()['forms'], true)) {
            return;
        }

        $person = $lines = [];
        foreach ($payload['fields'] as $field) {
            $value   = $payload['data'][$field['id']] ?? '';
            $value   = is_array($value) ? implode(', ', $value) : (string) $value;
            $lines[] = "{$field['label']}: {$value}";
            $means   = self::meaning($field['type'], $field['label']);
            if ($means !== null && $value !== '') {
                $person[$means] ??= $value;
            }
        }
        self::add($person, 'form', "Form \"{$payload['form_name']}\"", implode("\n", $lines));
    }

    /**
     * Add the message to the contact with this email address, or to a new lead.
     *
     * @param array{name?: string, email?: string, phone?: string, company?: string} $person
     */
    private static function add(array $person, string $source, string $subject, string $details): void
    {
        $email = strtolower(trim($person['email'] ?? ''));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= Contacts::TEXTS['email'] ? $email : '';
        $phone = self::line($person['phone'] ?? '', Contacts::TEXTS['phone']);
        if ($email === '' && $phone === '') {
            return; // Nobody could answer
        }
        $company = self::line($person['company'] ?? '', Contacts::TEXTS['name']);
        $name    = self::line($person['name'] ?? '', Contacts::TEXTS['contact_person']);

        $created = Tx::run(static function (Connection $db) use ($email, $phone, $company, $name, $source, $subject, $details): ?string {
            // Two messages from one person at the same moment make one lead
            $db->query('SELECT pg_advisory_xact_lock(hashtext(:who))');
            $db->arrayBind([':who' => 'erp-lead:' . ($email ?: $phone)]);
            $db->execute();

            $known = Model::on($db, 'erp_contacts')->select('id')->where($email !== '' ? 'email' : 'phone', $email ?: $phone)
                ->whereNull('deleted_at')->orderBy('created_at', 'ASC')->get(1);
            $id = $known['id'] ?? Contacts::save($db, null, [
                'kind' => $company !== '' ? 'company' : 'person', 'name' => $company ?: ($name ?: ($email ?: $phone)),
                'contact_person' => $company !== '' ? $name : '', 'email' => $email, 'phone' => $phone, 'is_lead' => 1, 'source' => $source,
            ]);
            Model::on($db, 'erp_contact_activities')->save([
                'contact_id' => $id, 'type' => 'note', 'subject' => self::line($subject, 200), 'details' => mb_substr($details, 0, 20000),
            ]);

            return $known ? null : (string) $id;
        });
        if ($created !== null) {
            Contacts::announce($created);
        }
    }

    /** What a form field asks for, from its type and its English or Indonesian label. */
    private static function meaning(string $type, string $label): ?string
    {
        return match (true) {
            $type === 'email' || preg_match('/\be-?mail\b/i', $label) === 1 => 'email',
            preg_match('/\b(company|organi[sz]ation|perusahaan|instansi)\b/i', $label) === 1 => 'company',
            in_array($type, ['tel', 'phone'], true) || preg_match('/\b(phone|mobile|whatsapp|telepon|telp|no\.? hp)\b/i', $label) === 1 => 'phone',
            preg_match('/\b(name|nama)\b/i', $label) === 1 => 'name',
            default => null,
        };
    }

    /** One line of visitor text, cut to fit its column. */
    private static function line(string $text, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($text))), 0, $max);
    }
}
