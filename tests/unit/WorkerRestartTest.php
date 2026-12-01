<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package expqueue
 */

use PHPUnit\Framework\TestCase;

/**
 * A long-running worker keeps the classes and settings of its start: it leaves when a restart is requested after it
 * started, or when the class autoload maps change.
 */
class WorkerRestartTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        foreach ( array( 'expqueuelock', 'expqueueworker' ) as $file )
        {
            if ( !class_exists( $file === 'expqueuelock' ? 'expQueueLock' : 'expQueueWorker' ) )
                require_once dirname( __DIR__, 2 ) . '/classes/' . $file . '.php';
        }
        $this->dir = sys_get_temp_dir() . '/expqueue-restart-' . getmypid() . '-' . mt_rand();
        mkdir( $this->dir, 0777, true );
        expQueueLock::setDirectory( $this->dir );
    }

    protected function tearDown(): void
    {
        @unlink( $this->dir . '/restart' );
        @rmdir( $this->dir );
        expQueueLock::setDirectory( null );
    }

    private function worker( float $startedAt, string $stamp ): object
    {
        $worker = ( new ReflectionClass( 'expQueueWorker' ) )->newInstanceWithoutConstructor();
        $set = function ( $startedAt, $stamp ) { $this->startedAt = $startedAt; $this->codeStamp = $stamp; };
        $set->call( $worker, $startedAt, $stamp );
        return $worker;
    }

    private function reason( object $worker ): ?string
    {
        return ( function () { return $this->staleReason(); } )->call( $worker );
    }

    public function testNoRequestAndUnchangedCodeKeepsTheWorker(): void
    {
        self::assertNull( expQueueWorker::restartRequestedAt() );
        self::assertNull( $this->reason( $this->worker( microtime( true ), expQueueWorker::codeStamp() ) ) );
    }

    public function testRequestAfterTheStartStopsTheWorker(): void
    {
        $worker = $this->worker( microtime( true ) - 10, expQueueWorker::codeStamp() );
        self::assertNotNull( expQueueWorker::requestRestart() );
        self::assertSame( 'restart', $this->reason( $worker ) );
    }

    public function testWorkerStartedAfterTheRequestKeepsRunning(): void
    {
        $at = expQueueWorker::requestRestart();
        self::assertNull( $this->reason( $this->worker( $at + 1, expQueueWorker::codeStamp() ) ) );
    }

    public function testChangedAutoloadMapsStopTheWorker(): void
    {
        self::assertSame( 'code-changed', $this->reason( $this->worker( microtime( true ), 'an older stamp' ) ) );
    }
}
