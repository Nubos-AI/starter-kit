<?php

declare(strict_types=1);

use App\Exceptions\Engine\BulkExportWithoutRowsException;
use App\Exceptions\Mail\SystemMailEnvelopeRejectedException;
use App\Exceptions\Temporal\SealBindingMismatchException;
use App\Support\Temporal\CompactActivityFailureInterceptor;
use App\Support\Temporal\ResetScopedInstancesInterceptor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Temporal\Client\ClientOptions;
use Temporal\Worker\WorkerFactoryInterface;

return [
    /**
     * Temporal server address
     */
    'address' => env('TEMPORAL_ADDRESS', '127.0.0.1:7233'),

    /**
     * TLS configuration (optional)
     * Allows to configure the client to use a secure connection to the server.
     */
    'tls' => [
        /**
         * Path to the client key file (/path/to/client.key)
         */
        'client_key' => env('TEMPORAL_TLS_CLIENT_KEY'),
        /**
         * Path to the client cert file (/path/to/client.pem)
         */
        'client_cert' => env('TEMPORAL_TLS_CLIENT_CERT'),
        /**
         * Path to the root CA certificate file (/path/to/ca.cert)
         */
        'root_ca' => env('TEMPORAL_TLS_ROOT_CA'),
        /**
         * Override server name (default is hostname) to verify against the server certificate
         */
        'server_name' => env('TEMPORAL_TLS_SERVER_NAME'),
    ],

    /**
     * Temporal namespace
     */
    'namespace' => env('TEMPORAL_NAMESPACE', ClientOptions::DEFAULT_NAMESPACE),

    /**
     * Default task queue
     */
    'queue' => WorkerFactoryInterface::DEFAULT_TASK_QUEUE,

    'schedules' => [
        'execution_timeout_seconds' => (int) env('TEMPORAL_SCHEDULE_EXECUTION_TIMEOUT', 3600),
        'execution_timeouts' => [
            'automation-relay' => 600,
            'periodic-scans' => 1800,
            'goal-progress' => 1800,
            'trash-purge' => 3600,
            'export-purge' => 3600,
            'import-purge' => 3600,
            'unverified-registration-purge' => 3600,
            'domain-claim-recheck' => 3600,
        ],
    ],

    /**
     * Default retry policy
     */
    'retry' => [

        /**
         * Default retry policy for workflows
         */
        'workflow' => [
            /**
             * Initial retry interval (in seconds)
             * Default: 1
             */
            'initial_interval' => null,

            /**
             * Retry interval increment
             * Default: 2.0
             */
            'backoff_coefficient' => null,

            /**
             * Maximum interval before fail
             * Default: 100 x initial_interval
             */
            'maximum_interval' => null,

            /**
             * Maximum attempts
             * Default: unlimited
             */
            'maximum_attempts' => null,
        ],

        /**
         * Default retry policy for activities
         */
        'activity' => [
            /**
             * Initial retry interval (in seconds)
             * Default: 1
             */
            'initial_interval' => null,

            /**
             * Retry interval increment
             * Default: 2.0
             */
            'backoff_coefficient' => null,

            /**
             * Maximum interval before fail
             * Default: 100 x initial_interval
             */
            'maximum_interval' => null,

            /**
             * Maximum attempts
             * Default: unlimited
             */
            'maximum_attempts' => null,
        ],
    ],

    'activity_limits' => [
        'maximum_attempts' => (int) env('TEMPORAL_ACTIVITY_MAXIMUM_ATTEMPTS', 5),
        'schedule_to_close' => (int) env('TEMPORAL_ACTIVITY_SCHEDULE_TO_CLOSE', 7200),
        'non_retryable' => [
            AuthorizationException::class,
            ModelNotFoundException::class,
            BulkExportWithoutRowsException::class,
            SealBindingMismatchException::class,
            SystemMailEnvelopeRejectedException::class,
        ],
    ],

    'processes' => [
        'update_timeout_seconds' => (int) env('TEMPORAL_PROCESS_UPDATE_TIMEOUT', 30),
        'first_step_timeout_seconds' => (int) env('TEMPORAL_PROCESS_FIRST_STEP_TIMEOUT', 600),
        'step_start_to_close_seconds' => (int) env('TEMPORAL_PROCESS_STEP_START_TO_CLOSE', 60),
    ],

    'failures' => [
        'message_limit' => (int) env('TEMPORAL_FAILURE_MESSAGE_LIMIT', 500),
    ],

    /**
     * Interceptors (middlewares) registered in the worker
     */
    'interceptors' => [
        ResetScopedInstancesInterceptor::class,
        CompactActivityFailureInterceptor::class,
    ],

    /**
     * Directories to watch when server is started with `--watch` flag
     */
    'watch' => [
        'app',
        'config',
    ],

    /**
     * Integrations options
     */
    'integrations' => [

        /**
         * Eloquent models serialization/deserialization options
         */
        'eloquent' => [
            /**
             * Default attribute key case conversion when serialize a model before sending to temporal.
             * Supported values: 'snake', 'camel', null.
             */
            'serialize_attribute_case' => null,

            /**
             * Default attribute key case conversion when deserializing payload received from temporal.
             * Supported values: 'snake', 'camel', null.
             */
            'deserialize_attribute_case' => null,

            /**
             * If true adds additional metadata fields (`__exists`, `__dirty`) to the serialized model to improve deserialization.
             * `__exists`: indicate that the model is saved to database.
             * `__dirty`: indicate that the model has unsaved changes. (original values are not included in the serialized payload but the deserialized model will be marked as dirty)
             */
            'include_metadata_field' => false,
        ],
    ],

    /**
     * Testing
     */
    'testing' => [
        /**
         * Run the temporal server in testing environment, set to false to use an external server.
         */
        'server' => env('TEMPORAL_TESTING_SERVER', true),

        /**
         * Enable time skipping
         */
        'time_skipping' => env('TEMPORAL_TESTING_SERVER_TIME_SKIPPING', false),

        /**
         * Enable debug output
         */
        'debug' => env('TEMPORAL_TESTING_DEBUG', false),
    ],
];
