<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package expqueue
 */

use PHPUnit\Framework\TestCase;

/**
 * The feature set jobs (classes/api/expqueueapioperations.php): complete descriptors, internal operations, who sees
 * which job, and a job answered without its payload, result or lease owner. Without the kernel: the interface of the
 * operation catalogue is stubbed when it is not there.
 */
class ApiOperationsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if ( !interface_exists( 'expApiOperationProvider' ) )
            eval( 'interface expApiOperationProvider {}' );
        require_once dirname( __DIR__, 2 ) . '/classes/api/expqueueapioperations.php';
    }

    public function testDescriptorsAreCompleteAndInternal()
    {
        $provider = new expQueueApiOperations();
        $operations = $provider->operations();
        $schemas = $provider->schemas();
        $this->assertSame( 'jobs', $provider->set() );
        $this->assertSame( array( 'jobs.list', 'jobs.get', 'jobs.cancel', 'jobs.retry' ), array_column( $operations, 'id' ) );
        foreach ( $operations as $operation )
            $this->assertTrue( $operation['internal'], $operation['id'] . ' is never public' );
        $this->assertSame( array( 'expqueue', 'manage' ), $operations[3]['policy'] );
        $refs = array();
        array_walk_recursive( $operations, function ( $v, $k ) use ( &$refs ) { if ( $k === '$ref' ) $refs[] = $v; } );
        array_walk_recursive( $schemas, function ( $v, $k ) use ( &$refs ) { if ( $k === '$ref' ) $refs[] = $v; } );
        foreach ( array_unique( $refs ) as $ref )
            $this->assertArrayHasKey( substr( $ref, strlen( '#/components/schemas/' ) ), $schemas );
        foreach ( array_keys( $schemas ) as $name )
            $this->assertStringStartsWith( 'Jobs', $name );
    }

    public function testWhoSeesAJob()
    {
        $job = array( 'user_id' => 14 );
        $this->assertTrue( expQueueApiOperations::maySee( $job, 14, false ), 'one\'s own' );
        $this->assertFalse( expQueueApiOperations::maySee( $job, 15, false ), 'someone else\'s' );
        $this->assertTrue( expQueueApiOperations::maySee( $job, 15, true ), 'with expqueue/view' );
    }

    public function testAJobHasNoPayloadResultOrLease()
    {
        $row = array( 'uuid' => '0b7c2a0e-1111', 'type' => 'expai.request', 'state' => 'running', 'summary' => 'Alt text for 12 images', 'user_id' => 14,
                      'created' => 100, 'started' => 110, 'finished' => 0, 'attempts' => 1, 'max_attempts' => 3, 'progress_done' => 3, 'progress_total' => 12,
                      'progress_percent' => 25.0, 'progress_message' => 'image 3 of 12', 'last_error' => 'timeout at sk-SECRET', 'lease_owner' => 'worker-LEASE',
                      'payload' => '{"key":"PAYLOAD"}', 'result' => '{"RESULT":1}', 'can_cancel' => true, 'can_retry' => false );
        $mine = expQueueApiOperations::jobAnswer( $row, 14, false );
        $other = expQueueApiOperations::jobAnswer( $row, 15, false );
        $json = json_encode( $mine );
        foreach ( array( 'PAYLOAD', 'RESULT', 'LEASE' ) as $hidden )
            $this->assertStringNotContainsString( $hidden, $json );
        $this->assertTrue( $mine['mine'] );
        $this->assertTrue( $mine['canCancel'] );
        $this->assertNotNull( $mine['lastError'], 'the owner sees why it failed' );
        $this->assertNull( $other['lastError'], 'someone else with expqueue/view does not' );
        $this->assertFalse( $other['canCancel'] );
        $this->assertSame( array( 'done' => 3, 'total' => 12, 'percent' => 25.0, 'message' => 'image 3 of 12' ), $mine['progress'] );
        $this->assertNull( $mine['finished'] );
        $this->assertNull( expQueueApiOperations::jobAnswer( array( 'progress_percent' => -1 ) + $row, 14, false )['progress']['percent'], 'unknown progress is null' );
        $this->assertSame( gmdate( 'c', 110 ), $mine['started'] );
    }
}
