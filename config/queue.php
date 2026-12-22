<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Workflow steps run on `redis-workflows`, kept off `default` so a big
    | loop can't hold up replies and mail. Its `retry_after` must stay above
    | the step job's 210s timeout, or a slow step would run twice. Without
    | Redis every job, long AI turns included, shares `database`, so its
    | `retry_after` stays above the longest job's timeout too.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis",
    |          "deferred", "background", "failover", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 960),
            'after_commit' => false,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            'block_for' => 0,
            'after_commit' => false,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 90),
            'block_for' => null,
            'after_commit' => false,
        ],

        'redis-long' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'long',
            'retry_after' => (int) env('LONG_QUEUE_RETRY_AFTER', 960),
            'block_for' => null,
            'after_commit' => false,
        ],

        'redis-workflows' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'workflows-execute',
            'retry_after' => (int) env('WORKFLOWS_QUEUE_RETRY_AFTER', 240),
            'block_for' => null,
            'after_commit' => false,
        ],

        'deferred' => [
            'driver' => 'deferred',
        ],

        'background' => [
            'driver' => 'background',
        ],

        'failover' => [
            'driver' => 'failover',
            'connections' => [
                'database',
                'deferred',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Long-Running Job Connection
    |--------------------------------------------------------------------------
    |
    | The connection long AI turns and other long jobs are dispatched on. On
    | Redis that's `redis-long`, whose `retry_after` is longer than their
    | timeouts; any other driver keeps the default connection.
    |
    */

    'long_running_connection' => env('LONG_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database') === 'redis' ? 'redis-long' : env('QUEUE_CONNECTION', 'database')),

    /*
    |--------------------------------------------------------------------------
    | Queue Lanes
    |--------------------------------------------------------------------------
    |
    | Under Horizon each busy area gets its own queue, so a flood of channel
    | replies, trigger events, a broadcast or long AI turns can't hold up the
    | rest. Email campaigns get their own lane so a big send can't delay
    | live updates. AI turns stay on the long-running connection. Without Redis every
    | job keeps its connection's default queue.
    |
    */

    'lanes' => (bool) env('QUEUE_LANES', env('QUEUE_CONNECTION', 'database') === 'redis')
        ? ['channels' => 'channels', 'triggers' => 'triggers', 'broadcasts' => 'broadcasts', 'campaigns' => 'campaigns', 'ai' => 'ai']
        : [],

    /*
    |--------------------------------------------------------------------------
    | Workflow Connection
    |--------------------------------------------------------------------------
    |
    | The connection workflow steps run on: `redis-workflows` on Redis,
    | otherwise the default connection.
    |
    */

    'workflows_connection' => env('WORKFLOWS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database') === 'redis' ? 'redis-workflows' : env('QUEUE_CONNECTION', 'database')),

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'failed_jobs',
    ],

];
