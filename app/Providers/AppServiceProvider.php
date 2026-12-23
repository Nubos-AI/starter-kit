<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Approvals\ApprovalOutcomeHandler;
use App\Contracts\Audit\ActorLabelSourceInterface;
use App\Contracts\ConfigBundle\ArtifactWriterInterface;
use App\Contracts\Dashboards\DashboardTileSourceInterface;
use App\Contracts\Engine\BulkDispatcherInterface;
use App\Contracts\Errors\ErrorPageComponentInterface;
use App\Contracts\Export\ExportDispatcherInterface;
use App\Contracts\Import\ImportDispatcherInterface;
use App\Contracts\Mail\SystemMailDispatcherInterface;
use App\Contracts\Modules\EditorOptionsContributorInterface;
use App\Contracts\Modules\ModuleAvailabilityInterface;
use App\Contracts\Modules\ObjectTypeModuleOwnersInterface;
use App\Contracts\Modules\ObjectTypeRolesInterface;
use App\Contracts\Modules\OutboundGuardInterface;
use App\Contracts\Modules\RecordCreationExtensionInterface;
use App\Contracts\Modules\RecordMutationExtensionInterface;
use App\Contracts\Modules\RecordPresentationExtensionInterface;
use App\Contracts\Modules\RecordRelocatedFieldsInterface;
use App\Contracts\Modules\RecordSuppliedValuesInterface;
use App\Contracts\Modules\RecordUpdateExtensionInterface;
use App\Contracts\Modules\TenantDeletionGuardInterface;
use App\Contracts\Modules\TenantProvisioningExtensionInterface;
use App\Contracts\Modules\UiModuleInterface;
use App\Contracts\Outbox\IdempotentOutboxHandler;
use App\Contracts\Outbox\OutboxWriter;
use App\Contracts\Promotion\PromotionDispatcherInterface;
use App\Contracts\Promotion\TenantPromotionSourceInterface;
use App\Contracts\Retention\RetentionCategoryInterface;
use App\Contracts\Sites\RobotsTxtProviderInterface;
use App\Contracts\Temporal\ProcessStarterInterface;
use App\Contracts\Tenancy\DomainClaimHolderInterface;
use App\Contracts\Tenancy\PlatformHostClaimInterface;
use App\Contracts\Tenancy\PublicSiteProviderInterface;
use App\Contracts\Tenancy\TenantSiteSourceInterface;
use App\Contracts\Views\DocumentHeadInterface;
use App\Enums\Users\UserStatus;
use App\Handlers\Approvals\ApprovalChangedOutboxHandler;
use App\Handlers\Engine\FieldMaintenanceOutboxHandler;
use App\Handlers\Engine\ObjectTypePurgedOutboxHandler;
use App\Handlers\Engine\RecordBackfillOutboxHandler;
use App\Handlers\Engine\RecordPurgedOutboxHandler;
use App\Handlers\Engine\RollupRecomputeOutboxHandler;
use App\Handlers\Formulas\FormulaBackfillOutboxHandler;
use App\Handlers\Promotion\PromotionApprovedOutboxHandler;
use App\Handlers\Reports\ReportIndexesOutboxHandler;
use App\Handlers\Users\UserInvitationOutboxHandler;
use App\Models\Abstracts\TypedRecord;
use App\Models\CustomRecord;
use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Models\RelationshipType;
use App\Models\Team;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Channels\TemporalMailChannel;
use App\Observers\RecordLinkCascadeObserver;
use App\Policies\Engine\CustomRecordPolicy;
use App\Support\Api\ObjectTypeDocumentTransformer;
use App\Support\Approvals\ApprovalOutcomeRegistry;
use App\Support\Approvals\PromotionRunOutcomeHandler;
use App\Support\Audit\AuditActorLabelResolver;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\Authorization\RowAccess\RecordAccessRuleCompiler;
use App\Support\Authorization\RowAccess\RowAccessEnforcement;
use App\Support\Authorization\RowAccess\TeamAccessRuleResolver;
use App\Support\ConfigBundle\ArtifactWriterRegistry;
use App\Support\ConfigBundle\TargetKeyResolver;
use App\Support\Dashboards\DashboardTileSources;
use App\Support\Engine\ObjectTypeBackingRegistry;
use App\Support\Engine\ObjectTypeFieldLookup;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Engine\RecordChangeRelayRequest;
use App\Support\Engine\RecordFilterCompiler;
use App\Support\Engine\RecordTitleResolver;
use App\Support\Engine\RollupDebounceStarter;
use App\Support\Engine\TemporalBulkDispatcher;
use App\Support\Errors\ErrorPageComponents;
use App\Support\Export\TemporalExportDispatcher;
use App\Support\ExtraColumns\ExtraColumnRegistry;
use App\Support\Goals\GoalProgressCalculator;
use App\Support\Import\TemporalImportDispatcher;
use App\Support\Mail\TemporalSystemMailDispatcher;
use App\Support\Modules\AllowAllModules;
use App\Support\Modules\AllowOutboundGuard;
use App\Support\Modules\AllowTenantDeletion;
use App\Support\Modules\DeferredRouteModuleCheck;
use App\Support\Modules\EditorOptions;
use App\Support\Modules\ExtensionDiagnostics;
use App\Support\Modules\ModuleAccess;
use App\Support\Modules\ModuleCatalog;
use App\Support\Modules\ModuleConfiguration;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\ModuleRequirementWriter;
use App\Support\Modules\NoObjectTypeModuleOwners;
use App\Support\Modules\NoObjectTypeRoles;
use App\Support\Modules\RecordExtensions;
use App\Support\Modules\RegisteredModuleComponents;
use App\Support\Modules\TenantProvisioningExtensions;
use App\Support\Modules\UiExtensionPoints;
use App\Support\Modules\UiExtensionSettings;
use App\Support\Modules\UiModuleRegistry;
use App\Support\Outbox\DatabaseOutboxWriter;
use App\Support\Promotion\TemporalPromotionDispatcher;
use App\Support\Promotion\UnavailableTenantPromotionSource;
use App\Support\Reports\ReportExpressionCompiler;
use App\Support\Reports\ReportLinkedFieldResolver;
use App\Support\Reports\ReportResultAssembler;
use App\Support\Reports\ReportRunner;
use App\Support\Retention\RetentionCategories;
use App\Support\Sites\RobotsTxtProviders;
use App\Support\Teams\TeamSegment;
use App\Support\Temporal\CoroutineResultDataConverter;
use App\Support\Temporal\GuardedPayloadConverter;
use App\Support\Temporal\TemporalProcessStarter;
use App\Support\Tenancy\DomainClaimHolders;
use App\Support\Tenancy\PublicSiteProviders;
use App\Support\Tenancy\TenantDomainClaims;
use App\Support\Tenancy\TenantSiteSources;
use App\Support\Tenancy\WelcomeTenantResolver;
use App\Support\Views\DocumentHeads;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Composer;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use ReflectionClass;
use Temporal\Client\ClientOptions;
use Temporal\Client\GRPC\ServiceClientInterface;
use Temporal\Client\ScheduleClient;
use Temporal\Client\ScheduleClientInterface;
use Temporal\Client\WorkflowClient;
use Temporal\Client\WorkflowClientInterface;
use Temporal\DataConverter\BinaryConverter;
use Temporal\DataConverter\DataConverter;
use Temporal\DataConverter\DataConverterInterface;
use Temporal\DataConverter\NullConverter;
use Temporal\DataConverter\ProtoConverter;
use Temporal\DataConverter\ProtoJsonConverter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(TenantPromotionSourceInterface::class, UnavailableTenantPromotionSource::class);
        $this->app->bindIf(OutboundGuardInterface::class, AllowOutboundGuard::class);
        $this->app->bindIf(TenantDeletionGuardInterface::class, AllowTenantDeletion::class);
        $this->app->bindIf(ModuleAvailabilityInterface::class, AllowAllModules::class);
        $this->app->bindIf(ObjectTypeModuleOwnersInterface::class, NoObjectTypeModuleOwners::class);
        $this->app->bindIf(ObjectTypeRolesInterface::class, NoObjectTypeRoles::class);

        $this->app->bind(DataConverterInterface::class, fn (): CoroutineResultDataConverter => new CoroutineResultDataConverter(new DataConverter(
            new NullConverter,
            new BinaryConverter,
            new ProtoJsonConverter,
            new ProtoConverter,
            new GuardedPayloadConverter,
        )));

        $this->app->scoped(RecordExtensions::class, fn (Application $app): RecordExtensions => new RecordExtensions($app->make(RegisteredModuleComponents::class), $app->tagged(RecordCreationExtensionInterface::class), $app->tagged(RecordPresentationExtensionInterface::class), $app->tagged(RecordMutationExtensionInterface::class), $app->tagged(RecordUpdateExtensionInterface::class), $app->tagged(RecordSuppliedValuesInterface::class), $app->tagged(RecordRelocatedFieldsInterface::class)));

        $this->app->scoped(TenantProvisioningExtensions::class, fn (Application $app): TenantProvisioningExtensions => new TenantProvisioningExtensions($app->tagged(TenantProvisioningExtensionInterface::class), $app->make(ModuleAccess::class)));

        $this->app->scoped(PublicSiteProviders::class, fn (Application $app): PublicSiteProviders => new PublicSiteProviders($app->make(RegisteredModuleComponents::class)->lazy(PublicSiteProviderInterface::class, $app->tagged(PublicSiteProviderInterface::class))));

        $this->app->scoped(DocumentHeads::class, fn (Application $app): DocumentHeads => new DocumentHeads($app->make(RegisteredModuleComponents::class)->lazy(DocumentHeadInterface::class, $app->tagged(DocumentHeadInterface::class), isUnfilteredWithoutTenant: true)));

        $this->app->scoped(ErrorPageComponents::class, fn (Application $app): ErrorPageComponents => new ErrorPageComponents($app->make(RegisteredModuleComponents::class)->lazy(ErrorPageComponentInterface::class, $app->tagged(ErrorPageComponentInterface::class), true)));
        $this->app->scoped(RetentionCategories::class, fn (Application $app): RetentionCategories => new RetentionCategories($app->make(RegisteredModuleComponents::class)->lazy(RetentionCategoryInterface::class, $app->tagged(RetentionCategoryInterface::class))));

        $this->app->scoped(RobotsTxtProviders::class, fn (Application $app): RobotsTxtProviders => new RobotsTxtProviders($app->make(RegisteredModuleComponents::class)->lazy(RobotsTxtProviderInterface::class, $app->tagged(RobotsTxtProviderInterface::class), isUnfilteredWithoutTenant: true)));

        $this->app->bind(WelcomeTenantResolver::class, fn (Application $app): WelcomeTenantResolver => new WelcomeTenantResolver($app->make(PublicSiteProviders::class), $app->make(RegisteredModuleComponents::class)->lazy(PlatformHostClaimInterface::class, $app->tagged(PlatformHostClaimInterface::class))));

        $this->app->tag([TenantDomainClaims::class], DomainClaimHolderInterface::class);
        $this->app->scoped(DomainClaimHolders::class, fn (Application $app): DomainClaimHolders => new DomainClaimHolders($app->make(RegisteredModuleComponents::class)->lazy(DomainClaimHolderInterface::class, $app->tagged(DomainClaimHolderInterface::class))));

        $this->app->scoped(TenantSiteSources::class, fn (Application $app): TenantSiteSources => new TenantSiteSources($app->make(RegisteredModuleComponents::class)->lazy(TenantSiteSourceInterface::class, $app->tagged(TenantSiteSourceInterface::class))));

        $this->app->scoped(DashboardTileSources::class, fn (Application $app): DashboardTileSources => new DashboardTileSources($app->make(RegisteredModuleComponents::class)->lazy(DashboardTileSourceInterface::class, $app->tagged(DashboardTileSourceInterface::class))));

        $this->app->scoped(AuditActorLabelResolver::class, fn (Application $app): AuditActorLabelResolver => new AuditActorLabelResolver($app->make('config'), $app->make(RegisteredModuleComponents::class)->lazy(ActorLabelSourceInterface::class, $app->tagged(ActorLabelSourceInterface::class))));

        $this->app->singleton(ModuleCatalog::class);

        $this->app->singleton(ExtraColumnRegistry::class);

        $this->app->scoped(ModuleRegistry::class);

        $this->app->scoped(ModuleAccess::class);

        $this->app->bind(DeferredRouteModuleCheck::class);

        $this->app->scoped(EditorOptions::class, fn (Application $app): EditorOptions => new EditorOptions($app->make(RegisteredModuleComponents::class)->lazy(EditorOptionsContributorInterface::class, $app->tagged(EditorOptionsContributorInterface::class))));

        $this->app->scoped(UiModuleRegistry::class, fn (Application $app): UiModuleRegistry => new UiModuleRegistry($app->tagged(UiModuleInterface::class), $app->make(ModuleRegistry::class), $app->make(ModuleCatalog::class), $app->make('config'), $app->make(UiExtensionSettings::class), $app->make(ObjectTypeRolesInterface::class), $app->make(ModuleConfiguration::class), $app->make(ModuleAccess::class)));

        $this->app->scoped(UiExtensionSettings::class);

        $this->app->scoped(UiExtensionPoints::class);

        $this->app->bind(ExtensionDiagnostics::class, fn (Application $app): ExtensionDiagnostics => new ExtensionDiagnostics($app->make(ModuleCatalog::class), $app->make('config'), $app->make(UiExtensionPoints::class), $app->make(RegisteredModuleComponents::class)->lazy(UiModuleInterface::class, $app->tagged(UiModuleInterface::class))));

        $this->app->scoped(ObjectTypeRegistry::class);
        $this->app->scoped(ObjectTypeBackingRegistry::class);
        $this->app->scoped(ObjectTypeFieldLookup::class);
        $this->app->scoped(FieldVisibilityResolver::class);
        $this->app->scoped(RecordTitleResolver::class);
        $this->app->scoped(RollupDebounceStarter::class);
        $this->app->scoped(RecordChangeRelayRequest::class);
        $this->app->scoped(RowAccessEnforcement::class);
        $this->app->scoped(TeamAccessRuleResolver::class);
        $this->app->scoped(RecordAccessRuleCompiler::class);

        $this->app->scoped(ScheduleClientInterface::class, fn (Application $app): ScheduleClientInterface => ScheduleClient::create(
            serviceClient: $app->make(ServiceClientInterface::class),
            options: (new ClientOptions)->withNamespace(config('temporal.namespace')),
            converter: $app->make(DataConverterInterface::class),
        ));

        $this->deferTemporalClient(WorkflowClientInterface::class, WorkflowClient::class);
        $this->deferTemporalClient(ScheduleClientInterface::class, ScheduleClient::class);

        $this->app->bind(ArtifactWriterRegistry::class, fn (Application $app): ArtifactWriterRegistry => new ArtifactWriterRegistry(
            $this->resolveArtifactWriters($app, $app->make(TargetKeyResolver::class)),
        ));

        $this->app->bind(ApprovalOutcomeRegistry::class, fn (Application $app): ApprovalOutcomeRegistry => new ApprovalOutcomeRegistry([
            ...$app->make(RegisteredModuleComponents::class)->lazy(ApprovalOutcomeHandler::class, $app->tagged(ApprovalOutcomeHandler::class)),
            $app->make(PromotionRunOutcomeHandler::class),
        ]));

        $this->app->when(GoalProgressCalculator::class)
            ->needs(ReportRunner::class)
            ->give(fn (Application $app): ReportRunner => new ReportRunner(
                $app->make(ReportExpressionCompiler::class),
                $app->make(RecordFilterCompiler::class),
                new ReportResultAssembler(1),
                $app->make(ReportLinkedFieldResolver::class),
            ));

        $this->app->when(ModuleRequirementWriter::class)
            ->needs(Composer::class)
            ->give(fn (Application $app): Composer => $app->make('composer'));

        $this->app->bind(ExportDispatcherInterface::class, TemporalExportDispatcher::class);
        $this->app->bind(ImportDispatcherInterface::class, TemporalImportDispatcher::class);
        $this->app->bind(OutboxWriter::class, DatabaseOutboxWriter::class);
        $this->app->bind(BulkDispatcherInterface::class, TemporalBulkDispatcher::class);
        $this->app->bind(PromotionDispatcherInterface::class, TemporalPromotionDispatcher::class);
        $this->app->bind(ProcessStarterInterface::class, TemporalProcessStarter::class);
        $this->app->bind(SystemMailDispatcherInterface::class, TemporalSystemMailDispatcher::class);
        $this->app->tag([RollupRecomputeOutboxHandler::class, RecordBackfillOutboxHandler::class, FormulaBackfillOutboxHandler::class, FieldMaintenanceOutboxHandler::class, ObjectTypePurgedOutboxHandler::class, RecordPurgedOutboxHandler::class, ReportIndexesOutboxHandler::class], IdempotentOutboxHandler::class);
        $this->app->tag([ApprovalChangedOutboxHandler::class, PromotionApprovedOutboxHandler::class], IdempotentOutboxHandler::class);
        $this->app->tag([UserInvitationOutboxHandler::class], IdempotentOutboxHandler::class);

        $this->app->afterResolving(ChannelManager::class, static function (ChannelManager $channels): void {
            $channels->extend('mail', fn (Application $app): TemporalMailChannel => $app->make(TemporalMailChannel::class));
        });
    }

    public function boot(): void
    {
        URL::defaults([TeamSegment::key() => null]);

        $this->configureDefaults();
        $this->configureTrustedProxies();
        $this->configureTenantContextPropagation();
        $this->configureAuthorization();
        $this->configureObservers();
        $this->configureObjectTypeRegistry();
        $this->configureExtraColumns();
        $this->configureApiDocs();
    }

    public function configureTrustedProxies(): void
    {
        $proxies = Str::of((string) config('tenancy.edge.trusted_proxies'))
            ->explode(',')
            ->map(static fn (string $proxy): string => trim($proxy))
            ->filter()
            ->values()
            ->all();

        if ($proxies === []) {
            TrustProxies::flushState();

            return;
        }

        TrustProxies::at($proxies);
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
    }

    /**
     * @return list<ArtifactWriterInterface>
     */
    protected function resolveArtifactWriters(Application $app, TargetKeyResolver $targetKeys): array
    {
        $configured = config('engine.config_bundle.writers');
        $contract = ArtifactWriterInterface::class;

        if (!is_array($configured)) {
            $type = get_debug_type($configured);

            throw new InvalidArgumentException("Configuration [engine.config_bundle.writers] must be an array of class names implementing [{$contract}], got [{$type}].");
        }

        $writers = [];

        foreach ($configured as $entry) {
            if (!is_string($entry) || !is_a($entry, $contract, true)) {
                $name = is_string($entry) ? $entry : get_debug_type($entry);

                throw new InvalidArgumentException("Entry [{$name}] in [engine.config_bundle.writers] must be a class name implementing [{$contract}].");
            }

            $writers[] = $app->make($entry, ['targetKeys' => $targetKeys]);
        }

        return $writers;
    }

    /**
     * @template TClient of object
     *
     * @param  class-string  $abstract
     * @param  class-string<TClient>  $concrete
     */
    protected function deferTemporalClient(string $abstract, string $concrete): void
    {
        $factory = $this->app->getBindings()[$abstract]['concrete'];

        $this->app->scoped($abstract, fn (Application $app): object => (new ReflectionClass($concrete))->newLazyProxy(
            fn (): object => $this->temporalClientOf($factory($app, []), $abstract, $concrete),
        ));
    }

    /**
     * @template TClient of object
     *
     * @param  class-string  $abstract
     * @param  class-string<TClient>  $concrete
     * @return TClient
     */
    protected function temporalClientOf(mixed $client, string $abstract, string $concrete): object
    {
        if (!$client instanceof $concrete) {
            $type = get_debug_type($client);

            throw new InvalidArgumentException("Binding [{$abstract}] must build an instance of [{$concrete}], got [{$type}].");
        }

        return $client;
    }

    protected function configureApiDocs(): void
    {
        Gate::define('viewApiDocs', fn (?User $user): bool => app()->environment('local'));

        if (!class_exists(Scramble::class)) {
            return;
        }

        Scramble::configure()->withDocumentTransformers(ObjectTypeDocumentTransformer::class);
    }

    protected function configureExtraColumns(): void
    {
        ExtraColumnRegistry::use($this->app->make(ExtraColumnRegistry::class));
    }

    protected function configureObjectTypeRegistry(): void
    {
        $forget = function (?string $objectTypeId = null): void {
            app(ObjectTypeRegistry::class)->forget($objectTypeId);
            app(ObjectTypeBackingRegistry::class)->forget();
            app(ObjectTypeFieldLookup::class)->forget($objectTypeId);
        };

        foreach (['saved', 'deleted', 'restored'] as $event) {
            ObjectType::{$event}(fn (ObjectType $type) => $forget((string) $type->getKey()));
            FieldDefinition::{$event}(fn (FieldDefinition $field) => $forget($field->object_type_id));
            RelationshipType::{$event}(function (RelationshipType $type) use ($forget): void {
                $forget($type->from_object_type_id);
                $forget($type->to_object_type_id);
            });
        }
    }

    protected function configureObservers(): void
    {
        Event::listen('eloquent.deleted: *', function (string $event, array $models): void {
            foreach ($models as $model) {
                if ($model instanceof Model && !$model instanceof CustomRecord) {
                    app(RecordLinkCascadeObserver::class)->deleted($model);
                }
            }
        });
    }

    protected function configureAuthorization(): void
    {
        Gate::policy(TypedRecord::class, CustomRecordPolicy::class);

        Gate::before(function (Authenticatable $user, string $ability, array $arguments = []): ?bool {
            if (!$user instanceof User) {
                return null;
            }

            $status = $user->getAttribute('status');

            if ($status instanceof UserStatus && !$status->canAuthenticate()) {
                return false;
            }

            if ($this->abilityIsPolicyBacked($ability, $arguments[0] ?? null)) {
                return null;
            }

            if ($user->isEscalatedAuthority() || $user->hasPermission($ability)) {
                return true;
            }

            return null;
        });
    }

    protected function abilityIsPolicyBacked(string $ability, mixed $target): bool
    {
        if ($target === null) {
            return false;
        }

        $policy = Gate::getPolicyFor($target);

        if ($policy === null) {
            return false;
        }

        $method = str_contains($ability, '-') ? Str::camel($ability) : $ability;

        return is_callable([$policy, $method]) || method_exists($policy, 'before');
    }

    protected function configureTenantContextPropagation(): void
    {
        Context::hydrated(fn (ContextRepository $context) => $this->rebindTenantContext($context));
    }

    public function rebindTenantContext(ContextRepository $context): void
    {
        app()->forgetInstance('current_tenant');
        app()->forgetInstance('current_team');

        if ($context->hasHidden('team_id')) {
            $team = Team::withoutTenantScope()->find($context->getHidden('team_id'));

            if ($team !== null) {
                app()->instance('current_team', $team);
            }
        }

        if ($context->hasHidden('tenant_id')) {
            $tenant = Tenant::query()->find($context->getHidden('tenant_id'));

            if ($tenant !== null) {
                app()->instance('current_tenant', $tenant);
            }
        }
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Markdown::withSecuredEncoding();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
