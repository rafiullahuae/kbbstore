<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\MailCredential;
use Illuminate\Support\Facades\Mail;

/**
 * Growth & Marketing -> Marketing Emails -> Sender (the owner, 2 January 2027):
 *
 *   "we need proper seperate email sender system which will work with our
 *    marketing emails campaigns ... seperately from google work space, bcz we
 *    want to send bulk emails, so we will connect another email server."
 *
 * A second mailer, `kbb_bulk`, used by marketing campaigns ONLY. Order mail,
 * password resets and every other store email keep the store's own mailer
 * (Store -> Mail, Google Workspace), so a bulk send can never slow or spoil
 * them, and the two reputations stay apart.
 *
 * Its settings live in ONE encrypted row (`mail_credentials`, id `bulk`,
 * cast encrypted:array): the password is ciphertext in the database and in
 * every backup, and none of it is in the `settings` map every shop page loads.
 * The password is write-only: nothing here returns it to a browser.
 *
 * Off, or half filled in, campaigns send exactly as they did before
 * (MailConfigurator::MAILER). On, the campaign's From, Message-ID domain and
 * send limits are the bulk sender's.
 */
class BulkSender
{
    public const ROW = 'bulk';

    public const MAILER = 'kbb_bulk';

    /**
     * Known sending services: their SMTP host, port and, for the DNS check,
     * the SPF include they publish. `custom` is any other server.
     * host '{region}' is filled from the Region box (Amazon SES).
     */
    public const PRESETS = [
        'ses' => ['label' => 'Amazon SES', 'host' => 'email-smtp.{region}.amazonaws.com', 'port' => 587, 'enc' => 'tls', 'spf' => 'amazonses.com', 'user' => ''],
        'brevo' => ['label' => 'Brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'enc' => 'tls', 'spf' => 'spf.brevo.com', 'user' => ''],
        'mailgun' => ['label' => 'Mailgun', 'host' => 'smtp.mailgun.org', 'port' => 587, 'enc' => 'tls', 'spf' => 'mailgun.org', 'user' => ''],
        'sendgrid' => ['label' => 'SendGrid', 'host' => 'smtp.sendgrid.net', 'port' => 587, 'enc' => 'tls', 'spf' => 'sendgrid.net', 'user' => 'apikey'],
        'postmark' => ['label' => 'Postmark (Broadcast)', 'host' => 'smtp-broadcasts.postmarkapp.com', 'port' => 587, 'enc' => 'tls', 'spf' => 'spf.mtasv.net', 'user' => ''],
        'custom' => ['label' => 'Other SMTP server', 'host' => '', 'port' => 587, 'enc' => 'tls', 'spf' => '', 'user' => ''],
    ];

    public const SES_REGIONS = ['me-central-1', 'eu-west-1', 'eu-central-1', 'us-east-1', 'us-west-2', 'ap-south-1', 'ap-southeast-1'];

    public const ENCRYPTIONS = ['tls', 'ssl'];

    public const RATE_DEFAULT = 120;

    public const RATE_MAX = 600;

    public const CAP_DEFAULT = 20000;

    public const CAP_MAX = 200000;

    /** Every key the row may hold. Nothing else is stored. */
    public const KEYS = ['enabled', 'preset', 'region', 'host', 'port', 'encryption', 'username', 'password',
        'from_name', 'from_email', 'reply_to', 'rate', 'cap', 'dkim_selector', 'last_test'];

    /** @var array<string, mixed>|null */
    private ?array $memo = null;

    /** @return array<string, mixed> */
    public function raw(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        try {
            $config = MailCredential::find(self::ROW)?->config;
        } catch (\Throwable) {
            $config = null;   // a missing table, or a row the key cannot decrypt
        }

        return $this->memo = is_array($config) ? $config : [];
    }

    public function forget(): void
    {
        $this->memo = null;
    }

    private function str(string $key): string
    {
        $v = $this->raw()[$key] ?? '';

        return is_scalar($v) ? trim((string) $v) : '';
    }

    /** What the admin screen may see: everything but the password, which is only "set" or not. */
    public function forAdmin(): array
    {
        return [
            'enabled' => (bool) ($this->raw()['enabled'] ?? false),
            'preset' => $this->preset(),
            'region' => $this->region(),
            'host' => $this->str('host'),
            'port' => $this->port(),
            'encryption' => $this->encryption(),
            'username' => $this->str('username'),
            'has_password' => $this->str('password') !== '',
            'from_name' => $this->str('from_name'),
            'from_email' => $this->str('from_email'),
            'reply_to' => $this->str('reply_to'),
            'rate' => $this->rate(),
            'cap' => $this->cap(),
            'dkim_selector' => $this->str('dkim_selector'),
            'last_test' => is_array($this->raw()['last_test'] ?? null) ? $this->raw()['last_test'] : null,
            'complete' => $this->complete(),
            'active' => $this->active(),
            'missing' => $this->missing(),
        ];
    }

    public function preset(): string
    {
        $p = $this->str('preset');

        return isset(self::PRESETS[$p]) ? $p : 'custom';
    }

    public function region(): string
    {
        $r = $this->str('region');

        return in_array($r, self::SES_REGIONS, true) ? $r : self::SES_REGIONS[0];
    }

    public function host(): string
    {
        $preset = self::PRESETS[$this->preset()];

        if ($this->preset() === 'custom') {
            return strtolower($this->str('host'));
        }

        return str_replace('{region}', $this->region(), $preset['host']);
    }

    public function port(): int
    {
        $p = (int) $this->str('port');

        return $p >= 1 && $p <= 65535 ? $p : (int) self::PRESETS[$this->preset()]['port'];
    }

    public function encryption(): string
    {
        $e = $this->str('encryption');

        return in_array($e, self::ENCRYPTIONS, true) ? $e : (string) self::PRESETS[$this->preset()]['enc'];
    }

    public function rate(): int
    {
        $v = (int) $this->str('rate');

        return $v > 0 ? min(self::RATE_MAX, $v) : self::RATE_DEFAULT;
    }

    public function cap(): int
    {
        $v = (int) $this->str('cap');

        return $v > 0 ? min(self::CAP_MAX, $v) : self::CAP_DEFAULT;
    }

    public function fromAddress(): string
    {
        $v = strtolower($this->str('from_email'));

        return filter_var($v, FILTER_VALIDATE_EMAIL) !== false ? $v : '';
    }

    public function fromName(): string
    {
        return $this->str('from_name');
    }

    public function fromDomain(): string
    {
        $from = $this->fromAddress();
        $at = strrpos($from, '@');
        $domain = $at === false ? '' : substr($from, $at + 1);

        return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) === 1 ? $domain : '';
    }

    /** @return list<string> the boxes still empty, in plain words */
    public function missing(): array
    {
        $out = [];

        if ($this->host() === '' || preg_match('/^[a-z0-9.-]+$/', $this->host()) !== 1) {
            $out[] = 'Server (host)';
        }
        if ($this->str('username') === '') {
            $out[] = 'Username';
        }
        if ($this->str('password') === '') {
            $out[] = 'Password / API key';
        }
        if ($this->fromAddress() === '') {
            $out[] = 'From email';
        }

        return $out;
    }

    public function complete(): bool
    {
        return $this->missing() === [];
    }

    /** Campaigns go through this sender only when it is switched on AND complete. */
    public function active(): bool
    {
        return (bool) ($this->raw()['enabled'] ?? false) && $this->complete();
    }

    /** @return array<string, mixed> the Laravel mailer config */
    public function mailerConfig(): array
    {
        $ssl = $this->encryption() === 'ssl';

        return [
            'transport' => 'smtp',
            'scheme' => $ssl ? 'smtps' : 'smtp',
            'host' => $this->host(),
            'port' => $this->port(),
            'username' => $this->str('username'),
            'password' => $this->str('password'),
            // STARTTLS is required, never optional: the password must not
            // cross the wire in the clear because an upgrade was refused.
            'require_tls' => ! $ssl,
            'local_domain' => $this->fromDomain() ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: null),
            'timeout' => 20,
            'from' => ['address' => $this->fromAddress(), 'name' => $this->fromName() ?: config('app.name')],
        ] + ($this->str('reply_to') !== '' ? ['reply_to' => ['address' => $this->str('reply_to'), 'name' => null]] : []);
    }

    /**
     * The mailer a campaign sends through: this one when active, the store's
     * otherwise. Configured once per process and rebuilt only when the
     * settings changed, so a long send keeps ONE open SMTP connection.
     */
    public function mailer(): string
    {
        if (! $this->active()) {
            return MailConfigurator::MAILER;
        }

        return $this->configure();
    }

    /** This server as a Laravel mailer, on or off (the test email uses it before it is switched on). */
    public function configure(): string
    {
        $config = $this->mailerConfig();

        if (config('mail.mailers.'.self::MAILER) !== $config) {
            config(['mail.mailers.'.self::MAILER => $config]);
            Mail::purge(self::MAILER);
        }

        return self::MAILER;
    }

    /**
     * Save what the screen sent. A blank password box keeps the stored one;
     * every value is checked against its own rule before it is kept.
     *
     * @return array{0: bool, 1: string}
     */
    public function save(array $in): array
    {
        $old = $this->raw();
        $new = $old;

        $preset = (string) ($in['preset'] ?? $this->preset());
        $new['preset'] = isset(self::PRESETS[$preset]) ? $preset : 'custom';
        $region = (string) ($in['region'] ?? '');
        $new['region'] = in_array($region, self::SES_REGIONS, true) ? $region : self::SES_REGIONS[0];

        $host = strtolower(trim((string) ($in['host'] ?? '')));
        if ($host !== '' && preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) !== 1) {
            return [false, 'The server name looks wrong. Example: smtp.example.com'];
        }
        $new['host'] = mb_substr($host, 0, 190);

        $port = (int) ($in['port'] ?? 0);
        $new['port'] = $port >= 1 && $port <= 65535 ? $port : (int) self::PRESETS[$new['preset']]['port'];
        $enc = (string) ($in['encryption'] ?? '');
        $new['encryption'] = in_array($enc, self::ENCRYPTIONS, true) ? $enc : 'tls';

        $new['username'] = mb_substr(trim((string) ($in['username'] ?? '')), 0, 255);
        $password = trim((string) ($in['password'] ?? ''));
        if ($password !== '') {
            $new['password'] = mb_substr($password, 0, 512);
        }

        $fromEmail = strtolower(trim((string) ($in['from_email'] ?? '')));
        if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            return [false, 'The From email is not a valid address.'];
        }
        $new['from_email'] = $fromEmail;
        $new['from_name'] = mb_substr(trim(strip_tags((string) ($in['from_name'] ?? ''))), 0, 80);

        $reply = strtolower(trim((string) ($in['reply_to'] ?? '')));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL) === false) {
            return [false, 'The Reply-To is not a valid address.'];
        }
        $new['reply_to'] = $reply;

        $rate = (int) ($in['rate'] ?? 0);
        $new['rate'] = $rate > 0 ? min(self::RATE_MAX, $rate) : self::RATE_DEFAULT;
        $cap = (int) ($in['cap'] ?? 0);
        $new['cap'] = $cap > 0 ? min(self::CAP_MAX, $cap) : self::CAP_DEFAULT;

        $selector = strtolower(trim((string) ($in['dkim_selector'] ?? '')));
        $new['dkim_selector'] = preg_match('/^[a-z0-9._-]{1,63}$/', $selector) === 1 ? $selector : '';

        $new['enabled'] = filter_var($in['enabled'] ?? false, FILTER_VALIDATE_BOOL);

        // A change to where or how it connects means the last test no longer proves anything.
        foreach (['preset', 'region', 'host', 'port', 'encryption', 'username', 'password', 'from_email'] as $k) {
            if (($old[$k] ?? null) !== ($new[$k] ?? null)) {
                unset($new['last_test']);
                break;
            }
        }

        $this->write($new);

        if ($new['enabled'] && ! $this->complete()) {
            return [true, 'Saved. It is switched on but still needs: '.implode(', ', $this->missing()).' -- until then campaigns keep using the store mailer.'];
        }

        return [true, $new['enabled'] ? 'Saved. Campaigns now send through this server.' : 'Saved. Switched off: campaigns use the store mailer.'];
    }

    /** Forget the password (and switch off, since it can no longer connect). */
    public function forgetPassword(): void
    {
        $row = $this->raw();
        unset($row['password'], $row['last_test']);
        $row['enabled'] = false;
        $this->write($row);
    }

    /** @param array<string, mixed> $config */
    private function write(array $config): void
    {
        $config = array_intersect_key($config, array_flip(self::KEYS));
        $row = MailCredential::firstOrNew(['id' => self::ROW]);
        $row->config = $config;
        $row->save();
        $this->memo = null;
    }

    /**
     * Connect, say hello, log in, and hang up -- no email sent. The server's
     * own refusal, if any, is what the owner reads (password never printed).
     *
     * @return array{ok: bool, message: string, ms: int}
     */
    public function testConnection(): array
    {
        if (! $this->complete()) {
            return $this->recordTest(false, 'Fill in first: '.implode(', ', $this->missing()).'.', 0);
        }

        $began = hrtime(true);

        try {
            $transport = $this->transport();
            $transport->start();
            $transport->stop();
        } catch (\Throwable $e) {
            return $this->recordTest(false, $this->explain($e), (int) ((hrtime(true) - $began) / 1e6));
        }

        return $this->recordTest(true, 'Connected to '.$this->host().' and logged in.', (int) ((hrtime(true) - $began) / 1e6));
    }

    /** Built here rather than through Mail:: so a test never touches the live mailer. */
    protected function transport(): \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport
    {
        $c = $this->mailerConfig();
        $t = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport($c['host'], $c['port'], $c['scheme'] === 'smtps');
        $t->setUsername($c['username']);
        $t->setPassword($c['password']);
        $t->setRequireTls($c['require_tls']);
        if ($c['local_domain']) {
            $t->setLocalDomain($c['local_domain']);
        }
        $stream = $t->getStream();
        if ($stream instanceof \Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream) {
            $stream->setTimeout(15);
        }

        return $t;
    }

    private function explain(\Throwable $e): string
    {
        $msg = $e->getMessage();
        $password = $this->str('password');
        if ($password !== '') {
            $msg = str_replace($password, '••••', $msg);
        }
        $msg = trim(preg_replace('/\s+/', ' ', $msg) ?? '');

        $hint = match (true) {
            stripos($msg, '535') !== false || stripos($msg, 'authentication') !== false => ' -- the username or password/API key is wrong.',
            stripos($msg, 'timed out') !== false || stripos($msg, 'Connection refused') !== false => ' -- the server did not answer on this port. Check the host and port (587 with TLS, or 465 with SSL).',
            stripos($msg, 'getaddrinfo') !== false || stripos($msg, 'resolve') !== false => ' -- that server name does not exist.',
            stripos($msg, 'TLS') !== false || stripos($msg, 'SSL') !== false || stripos($msg, 'crypto') !== false => ' -- the encryption does not match the port. Try TLS on 587 or SSL on 465.',
            default => '',
        };

        return mb_substr($msg, 0, 300).$hint;
    }

    /** @return array{ok: bool, message: string, ms: int} */
    private function recordTest(bool $ok, string $message, int $ms): array
    {
        $result = ['ok' => $ok, 'message' => $message, 'ms' => $ms, 'at' => now()->toIso8601String()];

        try {
            $row = $this->raw();
            $row['last_test'] = $result;
            $this->write($row);
        } catch (\Throwable) {
            // The answer still reaches the screen.
        }

        return $result;
    }

    /**
     * The sending domain's DNS, read live: SPF (one record, including the
     * service), DKIM (the selector the service gave), DMARC, and whether the
     * From domain can receive (MX) so replies and complaints land somewhere.
     *
     * @return array{domain: string, records: list<array{record: string, host: string, status: string, found: ?string, fix: string}>}
     */
    public function dnsReport(): array
    {
        $domain = $this->fromDomain();

        if ($domain === '') {
            return ['domain' => '', 'records' => []];
        }

        $include = (string) self::PRESETS[$this->preset()]['spf'];
        $records = [];

        // A server that cannot look DNS up at all must not report every
        // record as "missing" -- that would send the owner to fix records
        // that are fine.
        if (! $this->resolves($domain)) {
            return ['domain' => $domain, 'records' => [
                $this->row('DNS', $domain, 'unknown', null, 'Could not read DNS for '.$domain.' from this server just now. Try again in a minute; if it keeps failing, check the records at your DNS provider.'),
            ]];
        }

        $spf = array_values(array_filter($this->txt($domain), static fn (string $t) => stripos($t, 'v=spf1') === 0));
        $want = $include !== '' ? 'include:'.$include : 'your server\'s ip4: address or the include your provider gives';
        $records[] = match (true) {
            $spf === [] => $this->row('SPF', $domain, 'missing', null, 'Add ONE TXT record on '.$domain.': v=spf1 '.($include !== '' ? 'include:'.$include.' ' : '').'~all'),
            count($spf) > 1 => $this->row('SPF', $domain, 'problem', implode(' | ', $spf), 'There must be exactly one v=spf1 record. Merge them into one.'),
            $include !== '' && stripos($spf[0], $include) === false => $this->row('SPF', $domain, 'problem', $spf[0], 'Add '.$want.' to this record (before ~all), or inboxes will not believe the mail is yours.'),
            default => $this->row('SPF', $domain, 'ok', $spf[0], ''),
        };

        $selector = $this->str('dkim_selector');
        if ($selector === '') {
            $records[] = $this->row('DKIM', '<selector>._domainkey.'.$domain, 'unknown', null, 'Your sending service gives you DKIM records (TXT or CNAME) when you add the domain. Add them, then type the selector here so this check can read it.');
        } else {
            $host = $selector.'._domainkey.'.$domain;
            $found = $this->txt($host);
            $cname = $this->cname($host);
            $records[] = $found !== [] || $cname !== null
                ? $this->row('DKIM', $host, 'ok', $cname !== null ? 'CNAME '.$cname : mb_substr($found[0], 0, 90).(mb_strlen($found[0]) > 90 ? '…' : ''), '')
                : $this->row('DKIM', $host, 'missing', null, 'Nothing is published at '.$host.'. Add the DKIM record your sending service shows for this domain.');
        }

        $dmarcHost = '_dmarc.'.$domain;
        $dmarc = array_values(array_filter($this->txt($dmarcHost), static fn (string $t) => stripos($t, 'v=DMARC1') === 0));
        if ($dmarc === [] && substr_count($domain, '.') > 1) {
            // A subdomain is covered by its parent's DMARC (sp= or p=).
            $parent = substr($domain, strpos($domain, '.') + 1);
            $dmarc = array_values(array_filter($this->txt('_dmarc.'.$parent), static fn (string $t) => stripos($t, 'v=DMARC1') === 0));
            $dmarcHost = $dmarc !== [] ? '_dmarc.'.$parent : $dmarcHost;
        }
        $records[] = $dmarc === []
            ? $this->row('DMARC', '_dmarc.'.$domain, 'missing', null, 'Add a TXT record on _dmarc.'.$domain.': v=DMARC1; p=none; rua=mailto:'.($this->str('reply_to') ?: $this->fromAddress()).' -- Gmail and Yahoo require DMARC from bulk senders.')
            : $this->row('DMARC', $dmarcHost, 'ok', $dmarc[0], '');

        $records[] = $this->mx($domain)
            ? $this->row('MX', $domain, 'ok', 'receives mail', '')
            : $this->row('MX', $domain, 'problem', null, 'This domain cannot receive email, so replies bounce. Set a Reply-To that can receive, or add MX records.');

        return ['domain' => $domain, 'records' => $records];
    }

    /**
     * Can this server read TXT records at all? Asked of the domain itself and
     * then of gmail.com, which always publishes SPF: an empty answer for both
     * is a resolver that is not answering, not a domain without records.
     */
    protected function resolves(string $domain): bool
    {
        return $this->txt($domain) !== [] || $this->mx($domain) || $this->txt('gmail.com') !== [];
    }

    /** @return list<string> */
    protected function txt(string $host): array
    {
        try {
            $rows = @dns_get_record($host, DNS_TXT);
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $t = isset($r['entries']) && is_array($r['entries']) ? implode('', $r['entries']) : (string) ($r['txt'] ?? '');
            if ($t !== '') {
                $out[] = $t;
            }
        }

        return $out;
    }

    protected function cname(string $host): ?string
    {
        try {
            $rows = @dns_get_record($host, DNS_CNAME);
        } catch (\Throwable) {
            return null;
        }

        return is_array($rows) && isset($rows[0]['target']) ? (string) $rows[0]['target'] : null;
    }

    protected function mx(string $domain): bool
    {
        try {
            $rows = @dns_get_record($domain, DNS_MX);
        } catch (\Throwable) {
            return false;
        }

        return is_array($rows) && $rows !== [];
    }

    private function row(string $record, string $host, string $status, ?string $found, string $fix): array
    {
        return ['record' => $record, 'host' => $host, 'status' => $status, 'found' => $found, 'fix' => $fix];
    }
}
