<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Whether this application can run on more than one server.
 *
 * Every check here is about the same failure: state written to one machine's
 * local disk. It works perfectly on one server and breaks the moment there are
 * two, in ways that look random — a session that logs you out on every other
 * request, a photograph that 404s half the time, a cache that disagrees with
 * itself. These assert the shape of the configuration rather than trusting a
 * README that says it is fine.
 */
class StatelessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Drivers that keep state on the local filesystem or in this process.
     *
     * @var list<string>
     */
    private const LOCAL_ONLY = ['file', 'array', 'cookie'];

    /**
     * @return list<array{string, string}>
     */
    public static function sharedDrivers(): array
    {
        return [
            'session' => ['session.driver', 'SESSION_DRIVER'],
            'cache' => ['cache.default', 'CACHE_STORE'],
            'queue' => ['queue.default', 'QUEUE_CONNECTION'],
        ];
    }

    /**
     * The shipped example must not put a second server into a broken state by
     * default. Whoever copies .env.example to .env on a load-balanced install
     * is not going to audit these three lines first.
     */
    #[DataProvider('sharedDrivers')]
    public function test_the_example_environment_configures_a_shared_driver(string $key, string $variable)
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        preg_match("/^{$variable}=(.*)$/m", $example, $matches);

        $value = trim($matches[1] ?? '');

        $this->assertNotContains(
            $value,
            self::LOCAL_ONLY,
            "{$variable} is '{$value}' in .env.example, which keeps state on one machine.",
        );
    }

    /**
     * Sessions in the cache, and the cache in Redis, is one store rather than
     * two -- but only if the session's own store is the shared one.
     */
    public function test_the_session_cache_store_is_shared_when_sessions_use_the_cache()
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        preg_match('/^SESSION_DRIVER=(.*)$/m', $example, $driver);

        if (trim($driver[1] ?? '') !== 'cache') {
            $this->markTestSkipped('Sessions do not use the cache driver.');
        }

        preg_match('/^SESSION_STORE=(.*)$/m', $example, $store);

        $this->assertNotContains(
            trim($store[1] ?? ''),
            self::LOCAL_ONLY,
            'SESSION_STORE keeps sessions on one machine.',
        );
    }

    /**
     * Redis is the shared store, and the subsystems are on separate logical
     * databases so that flushing one cannot take out the others.
     */
    public function test_redis_keeps_each_subsystem_on_its_own_database()
    {
        $databases = [];

        foreach (['default', 'cache', 'session', 'queue'] as $connection) {
            $config = config("database.redis.{$connection}");

            $this->assertIsArray($config, "The '{$connection}' Redis connection is missing.");

            $databases[$connection] = $config['database'] ?? null;
        }

        $this->assertSame(
            count($databases),
            count(array_unique($databases)),
            'Two Redis connections share a database: flushing one would clear the other.',
        );
    }

    // -- the filesystem ------------------------------------------------------

    /**
     * The one that actually loses data. An upload handled by server A is a 404
     * from server B for as long as the media disk is local.
     */
    public function test_the_media_disk_can_be_pointed_at_object_storage()
    {
        $this->assertSame(
            's3',
            config('filesystems.disks.s3.driver'),
            'There is no S3-compatible disk for media to move to.',
        );

        $this->assertTrue(
            config('filesystems.disks.s3.throw'),
            'A failed write to object storage must throw: silently losing a photograph is worse than an error.',
        );
    }

    /**
     * Nothing private may be written to a public disk, and the public one is
     * the only disk served over HTTP.
     */
    public function test_the_private_disk_is_not_publicly_readable()
    {
        $this->assertNull(config('filesystems.disks.local.url'));
        $this->assertNotSame('public', config('filesystems.disks.local.visibility'));
    }

    // -- the database --------------------------------------------------------

    /**
     * The shape has to exist before it is needed, because the moment it is
     * needed is the worst moment to restructure the connection config.
     */
    public function test_the_database_connection_is_shaped_for_a_read_replica()
    {
        $mysql = config('database.connections.mysql');

        $this->assertIsArray($mysql['read'] ?? null, 'No read connection is configured.');
        $this->assertIsArray($mysql['write'] ?? null, 'No write connection is configured.');
    }

    /**
     * Without sticky, a member who uploads and is redirected to "your photo is
     * in" can have that page answered by a replica that has not caught up, and
     * is told their upload did not happen.
     */
    public function test_reads_stick_to_the_primary_after_a_write()
    {
        $this->assertTrue(
            config('database.connections.mysql.sticky'),
            'Reads must stick to the primary within a request that has written.',
        );
    }

    /**
     * Both halves point at the same host until a replica exists, so turning
     * one on is an environment variable rather than a deployment.
     */
    public function test_the_replica_defaults_to_the_primary()
    {
        $mysql = config('database.connections.mysql');

        $this->assertSame($mysql['write']['host'], $mysql['read']['host']);
    }

    // -- the queues ----------------------------------------------------------

    /**
     * config/horizon.php runs supervisor-media on the 'media' queue with a
     * 300-second timeout, so that a backlog of image conversions cannot sit in
     * front of notifications and point credits.
     *
     * Left at the package default of '' the conversions land on 'default'
     * instead: that supervisor idles with nothing to do while the starvation
     * it exists to prevent happens on the other one. The Horizon comment had
     * been describing an arrangement the configuration did not produce.
     */
    public function test_image_conversions_run_on_their_own_queue()
    {
        $queue = config('media-library.queue_name');

        $this->assertNotSame('', $queue, 'Conversions fall back to the default queue.');

        $supervisors = config('horizon.defaults');
        $media = $supervisors['supervisor-media']['queue'] ?? [];

        $this->assertContains(
            $queue,
            (array) $media,
            "No Horizon supervisor consumes the '{$queue}' queue.",
        );
    }

    /**
     * Conversions are slow by nature, so the supervisor that runs them needs
     * more room than the one running short jobs.
     */
    public function test_the_media_supervisor_allows_longer_jobs()
    {
        $default = config('horizon.defaults.supervisor-default');
        $media = config('horizon.defaults.supervisor-media');

        $this->assertGreaterThan($default['timeout'], $media['timeout']);
        $this->assertGreaterThan($default['memory'], $media['memory']);
    }

    // -- the health check ----------------------------------------------------

    /**
     * A load balancer needs somewhere to ask, and it must answer without a
     * session, without auth, and without being redirected.
     */
    public function test_the_health_check_answers_without_authentication()
    {
        $this->get('/up')->assertOk();
    }
}
