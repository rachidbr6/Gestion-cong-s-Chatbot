<?php

declare(strict_types=1);

namespace Conges;

use Conges\Assistant\Assistant;
use Conges\Assistant\IntentClassifier;
use Conges\Calendar\HolidayCalendar;
use Conges\Calendar\WorkingDays;
use Conges\Clock\Clock;
use Conges\Clock\SystemClock;
use Conges\Database\Db;
use Conges\Hr\HrService;
use Conges\Leave\ApprovalRouter;
use Conges\Leave\Balances;
use Conges\Leave\Coverage;
use Conges\Leave\LeavePolicy;
use Conges\Leave\LeaveService;
use Conges\Repository\AuditLog;
use Conges\Repository\HolidayRepository;
use Conges\Repository\LeaveRepository;
use Conges\Repository\LedgerRepository;
use Conges\Repository\NotificationRepository;
use Conges\Repository\OrgRepository;
use Conges\Repository\UserRepository;
use Conges\Security\LoginThrottle;
use Conges\Stats\StatsService;
use Conges\Support\Dates;
use DateTimeZone;

/**
 * Assemblage des services. Les services sont recréés à chaque requête
 * (reset()), ce qui garde le calendrier et l'organigramme à jour ;
 * seul le modèle de l'assistant est conservé.
 */
final class App
{
    private Clock $clock;

    private ?Db $db;

    private ?IntentClassifier $classifier = null;

    private ?UserRepository $users = null;

    private ?OrgRepository $org = null;

    private ?LeaveRepository $leaves = null;

    private ?LedgerRepository $ledger = null;

    private ?AuditLog $audit = null;

    private ?NotificationRepository $notifications = null;

    private ?HolidayRepository $holidays = null;

    private ?WorkingDays $workingDays = null;

    private ?ApprovalRouter $router = null;

    private ?LeavePolicy $policy = null;

    private ?LeaveService $leaveService = null;

    private ?Balances $balances = null;

    private ?Coverage $coverage = null;

    private ?HrService $hr = null;

    private ?StatsService $stats = null;

    private ?LoginThrottle $throttle = null;

    private ?Assistant $assistant = null;

    public function __construct(
        public readonly Config $config,
        public readonly string $root,
        ?Db $db = null,
        ?Clock $clock = null,
    ) {
        $timezone = new DateTimeZone($config->string('app.timezone', 'Africa/Casablanca'));
        Dates::setTimezone($timezone);
        date_default_timezone_set($timezone->getName());
        $this->db = $db;
        $this->clock = $clock ?? new SystemClock($timezone);
    }

    public static function fromRoot(string $root): self
    {
        return new self(Config::load($root . '/config'), $root);
    }

    /** Oublie les services d'une requête à l'autre (le modèle de l'assistant est gardé). */
    public function reset(): void
    {
        $this->users = $this->org = $this->leaves = $this->ledger = $this->audit = $this->notifications = $this->holidays = null;
        $this->workingDays = $this->router = $this->policy = $this->leaveService = $this->balances = $this->coverage = null;
        $this->hr = $this->stats = $this->throttle = $this->assistant = null;
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function db(): Db
    {
        return $this->db ??= Db::connect($this->config);
    }

    public function basePath(): string
    {
        return rtrim($this->config->string('app.base_path'), '/');
    }

    public function users(): UserRepository
    {
        return $this->users ??= new UserRepository($this->db());
    }

    public function org(): OrgRepository
    {
        return $this->org ??= new OrgRepository($this->db(), $this->users());
    }

    public function leaves(): LeaveRepository
    {
        return $this->leaves ??= new LeaveRepository($this->db());
    }

    public function ledger(): LedgerRepository
    {
        return $this->ledger ??= new LedgerRepository($this->db());
    }

    public function audit(): AuditLog
    {
        return $this->audit ??= new AuditLog($this->db());
    }

    public function notifications(): NotificationRepository
    {
        return $this->notifications ??= new NotificationRepository($this->db());
    }

    public function holidays(): HolidayRepository
    {
        return $this->holidays ??= new HolidayRepository($this->db());
    }

    public function workingDays(): WorkingDays
    {
        if ($this->workingDays === null) {
            /** @var array<string, array{label: string, since?: int}> $fixed */
            $fixed = $this->config->array('calendar.fixed_holidays');
            /** @var list<int> $weekdays */
            $weekdays = array_values(array_map('intval', $this->config->array('calendar.working_days')));
            $this->workingDays = new WorkingDays(new HolidayCalendar($fixed, $this->holidays()->all()), $weekdays);
        }

        return $this->workingDays;
    }

    public function router(): ApprovalRouter
    {
        return $this->router ??= new ApprovalRouter($this->org(), $this->users());
    }

    public function policy(): LeavePolicy
    {
        return $this->policy ??= new LeavePolicy($this->config, $this->clock, $this->workingDays(), $this->leaves(), $this->ledger());
    }

    public function leaveService(): LeaveService
    {
        return $this->leaveService ??= new LeaveService(
            $this->db(),
            $this->clock,
            $this->policy(),
            $this->router(),
            $this->leaves(),
            $this->ledger(),
            $this->audit(),
            $this->notifications(),
            $this->users(),
            $this->org(),
        );
    }

    public function balances(): Balances
    {
        return $this->balances ??= new Balances($this->ledger(), $this->leaves());
    }

    public function coverage(): Coverage
    {
        return $this->coverage ??= new Coverage(
            $this->leaves(),
            $this->users(),
            $this->workingDays(),
            $this->config->float('leave.coverage_min_present', 0.5),
        );
    }

    public function hr(): HrService
    {
        return $this->hr ??= new HrService(
            $this->db(),
            $this->clock,
            $this->config,
            $this->users(),
            $this->org(),
            $this->ledger(),
            $this->holidays(),
            $this->audit(),
        );
    }

    public function stats(): StatsService
    {
        return $this->stats ??= new StatsService($this->leaves(), $this->audit(), $this->org(), $this->workingDays());
    }

    public function throttle(): LoginThrottle
    {
        return $this->throttle ??= new LoginThrottle(
            $this->db(),
            $this->config->int('security.login_max_attempts', 5),
            $this->config->int('security.login_window_minutes', 15),
        );
    }

    public function classifier(): IntentClassifier
    {
        return $this->classifier ??= IntentClassifier::cached(
            $this->root . '/resources/assistant/train.tsv',
            $this->root . '/var/cache',
        );
    }

    public function assistant(): Assistant
    {
        return $this->assistant ??= new Assistant(
            $this->classifier(),
            $this->clock,
            $this->config,
            $this->balances(),
            $this->leaves(),
            $this->audit(),
            $this->router(),
            $this->users(),
            $this->workingDays(),
            $this->stats(),
            $this->basePath(),
        );
    }
}
