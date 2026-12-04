<?php
/**
 * The feature set jobs (doc/jobs-api.md) of the Exponential API contract: the jobs of the job queue for front ends and
 * dashboards (progress of an export, an import, an AI request ...).
 *
 *   GET  /api/content/v1/jobs/jobs                 jobsList     jobs, newest first: the requester's own, or all with expqueue/view
 *   GET  /api/content/v1/jobs/jobs/{uuid}          jobsGet      one job with its progress
 *   POST /api/content/v1/jobs/jobs/{uuid}/cancel   jobsCancel   cancel a job: one's own, or any with expqueue/manage
 *   POST /api/content/v1/jobs/jobs/{uuid}/retry    jobsRetry    run a dead or cancelled job again (expqueue/manage)
 *
 * For signed-in users, never a public request. A job is answered with its state, progress and summary; never its
 * payload, checkpoint, result data or lease owner (they may hold content, addresses or keys). A job the requester may
 * not see answers 404, like an unknown one. Cancelling and retrying are audited by the queue (system.queue.job.*).
 *
 * Only on an Exponential kernel with the operation catalogue (the interface expApiOperationProvider); elsewhere this
 * file defines nothing. Off until a siteaccess sets rest.ini [ApiOperationSettings] EnabledSetList[]=jobs.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package expqueue
 */

if ( interface_exists( 'expApiOperationProvider' ) )
{

class expQueueApiOperations implements expApiOperationProvider
{
    const STATES = array( 'queued', 'ready', 'running', 'retry', 'held', 'done', 'dead', 'cancelled' );

    public function set()
    {
        return 'jobs';
    }

    public function description()
    {
        return 'The jobs of the job queue: own jobs or all of them, progress, cancel and retry.';
    }

    public function version()
    {
        return '1';
    }

    public function isAvailable()
    {
        return class_exists( 'expQueue' ) && class_exists( 'expQueueJob' );
    }

    public function schemas()
    {
        $string = array( 'type' => 'string' );
        $nullableString = array( 'type' => array( 'string', 'null' ) );
        $int = array( 'type' => 'integer' );
        return array(
            'JobsProgress' => array( 'type' => 'object', 'required' => array( 'done', 'total', 'percent', 'message' ),
                                     'properties' => array( 'done' => $int, 'total' => $int, 'percent' => array( 'type' => array( 'number', 'null' ) ), 'message' => $string ) ),
            'JobsJob' => array( 'type' => 'object',
                                'required' => array( 'uuid', 'type', 'state', 'summary', 'mine', 'created', 'started', 'finished', 'attempts', 'maxAttempts', 'progress',
                                                     'lastError', 'canCancel', 'canRetry' ),
                                'properties' => array(
                                    'uuid' => $string, 'type' => array( 'type' => 'string', 'description' => 'The handler (expai.request, image.alias ...).' ),
                                    'state' => array( 'type' => 'string', 'enum' => self::STATES ),
                                    'summary' => $string,
                                    'mine' => array( 'type' => 'boolean', 'description' => 'The requester started it.' ),
                                    'created' => $string, 'started' => $nullableString, 'finished' => $nullableString,
                                    'attempts' => $int, 'maxAttempts' => $int,
                                    'progress' => array( '$ref' => '#/components/schemas/JobsProgress' ),
                                    'lastError' => $nullableString,
                                    'canCancel' => array( 'type' => 'boolean', 'description' => 'This requester may cancel it now.' ),
                                    'canRetry' => array( 'type' => 'boolean', 'description' => 'This requester may run it again now.' ),
                                ) ),
            'JobsJobs' => array( 'type' => 'object', 'required' => array( 'total', 'offset', 'limit', 'items' ),
                                 'properties' => array( 'total' => $int, 'offset' => $int, 'limit' => $int,
                                                        'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/JobsJob' ) ) ) ),
        );
    }

    public function operations()
    {
        $uuid = array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'uuid' ),
                       'properties' => array( 'uuid' => array( 'type' => 'string', 'pattern' => '^[0-9a-fA-F-]{8,64}$' ) ) );
        $job = array( '$ref' => '#/components/schemas/JobsJob' );
        return array(
            array( 'id' => 'jobs.list', 'http' => array( 'GET', '/jobs' ), 'summary' => 'Jobs, newest first: the requester\'s own, or every job with expqueue/view.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array(
                       'state' => array( 'type' => 'string', 'enum' => self::STATES ),
                       'type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_.\-]{1,100}$' ),
                       'mine' => array( 'type' => 'boolean', 'description' => 'Only own jobs, also with expqueue/view.' ),
                       'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
                       'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/JobsJobs' ), 'policy' => 'user', 'internal' => true, 'handler' => array( __CLASS__, 'listJobs' ) ),
            array( 'id' => 'jobs.get', 'http' => array( 'GET', '/jobs/{uuid}' ), 'summary' => 'One job with its state and progress.',
                   'input' => $uuid, 'output' => $job, 'policy' => 'user', 'internal' => true, 'handler' => array( __CLASS__, 'get' ) ),
            array( 'id' => 'jobs.cancel', 'kind' => 'mutation', 'http' => array( 'POST', '/jobs/{uuid}/cancel' ),
                   'summary' => 'Cancel a job that has not finished: one\'s own, or any with expqueue/manage. A running job stops at its next step.',
                   'input' => $uuid, 'output' => $job, 'policy' => 'user', 'internal' => true, 'handler' => array( __CLASS__, 'cancel' ) ),
            array( 'id' => 'jobs.retry', 'kind' => 'mutation', 'http' => array( 'POST', '/jobs/{uuid}/retry' ),
                   'summary' => 'Run a dead or cancelled job again (expqueue/manage).',
                   'input' => $uuid, 'output' => $job, 'policy' => array( 'expqueue', 'manage' ), 'internal' => true, 'handler' => array( __CLASS__, 'retry' ) ),
        );
    }

    // ------------------------------------------------------------------ rights

    /**
     * @return bool the user holds the expqueue function without limitation
     */
    protected static function holds( $user, $function )
    {
        $access = $user->hasAccessTo( 'expqueue', $function );
        return isset( $access['accessWord'] ) && $access['accessWord'] === 'yes';
    }

    /**
     * @param array $job expQueueJob::toArray( false )
     * @param int $userID
     * @param bool $mayView expqueue/view
     * @return bool the user may see the job
     */
    public static function maySee( array $job, $userID, $mayView )
    {
        return $mayView || (int)$job['user_id'] === (int)$userID;
    }

    /**
     * @return expQueueJob the job, when the requester may see it
     * @throws expApiProblem 404
     */
    protected static function visibleJob( $uuid, expApiOperationCall $call )
    {
        $job = expQueueJob::fetchByUUID( (string)$uuid );
        if ( !$job instanceof expQueueJob || !self::maySee( $job->toArray( false ), (int)$call->user->attribute( 'contentobject_id' ), self::holds( $call->user, 'view' ) ) )
            throw new expApiProblem( 404, "There is no job $uuid this user may see." );
        return $job;
    }

    /**
     * @param array $job expQueueJob::toArray( false ) plus summary, progress_percent, can_cancel, can_retry
     * @param int $userID
     * @param bool $mayManage expqueue/manage
     * @return array JobsJob: never the payload, checkpoint, result or lease owner
     */
    public static function jobAnswer( array $job, $userID, $mayManage )
    {
        $time = function ( $value ) { return (int)$value > 0 ? gmdate( 'c', (int)$value ) : null; };
        $mine = (int)$job['user_id'] === (int)$userID && (int)$userID > 0;
        $state = in_array( (string)$job['state'], self::STATES, true ) ? (string)$job['state'] : 'queued';
        return array(
            'uuid' => (string)$job['uuid'], 'type' => (string)$job['type'], 'state' => $state, 'summary' => (string)( $job['summary'] ?? '' ),
            'mine' => $mine, 'created' => (string)$time( $job['created'] ), 'started' => $time( $job['started'] ?? 0 ), 'finished' => $time( $job['finished'] ?? 0 ),
            'attempts' => (int)( $job['attempts'] ?? 0 ), 'maxAttempts' => (int)( $job['max_attempts'] ?? 0 ),
            'progress' => array( 'done' => (int)( $job['progress_done'] ?? 0 ), 'total' => (int)( $job['progress_total'] ?? 0 ),
                                 'percent' => isset( $job['progress_percent'] ) && $job['progress_percent'] !== null && (float)$job['progress_percent'] >= 0 ? (float)$job['progress_percent'] : null,
                                 'message' => (string)( $job['progress_message'] ?? '' ) ),
            'lastError' => ( $mine || $mayManage ) && (string)( $job['last_error'] ?? '' ) !== '' ? (string)$job['last_error'] : null,
            'canCancel' => !empty( $job['can_cancel'] ) && ( $mine || $mayManage ),
            'canRetry' => !empty( $job['can_retry'] ) && $mayManage,
        );
    }

    protected static function answer( expQueueJob $job, expApiOperationCall $call )
    {
        $row = $job->toArray( false ) + array( 'summary' => $job->summary(), 'progress_percent' => $job->progressPercent(),
                                                'can_cancel' => $job->canCancel(), 'can_retry' => $job->canRetry() );
        return self::jobAnswer( $row, (int)$call->user->attribute( 'contentobject_id' ), self::holds( $call->user, 'manage' ) );
    }

    // ------------------------------------------------------------------ handlers

    public static function listJobs( array $input, expApiOperationCall $call )
    {
        $userID = (int)$call->user->attribute( 'contentobject_id' );
        $filter = array();
        if ( !empty( $input['mine'] ) || !self::holds( $call->user, 'view' ) )
            $filter['user_id'] = $userID;
        if ( isset( $input['state'] ) )
            $filter['state'] = (string)$input['state'];
        if ( isset( $input['type'] ) )
            $filter['type'] = (string)$input['type'];
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 50;
        $offset = isset( $input['offset'] ) ? (int)$input['offset'] : 0;
        $items = array();
        foreach ( expQueue::listJobs( $filter, $offset, $limit ) as $job )
            $items[] = self::answer( $job, $call );
        return array( 'total' => (int)expQueue::count( $filter ), 'offset' => $offset, 'limit' => $limit, 'items' => $items );
    }

    public static function get( array $input, expApiOperationCall $call )
    {
        return self::answer( self::visibleJob( $input['uuid'], $call ), $call );
    }

    public static function cancel( array $input, expApiOperationCall $call )
    {
        $job = self::visibleJob( $input['uuid'], $call );
        $mine = (int)$job->attribute( 'user_id' ) === (int)$call->user->attribute( 'contentobject_id' );
        if ( !$mine && !self::holds( $call->user, 'manage' ) )
            throw new expApiProblem( 403, 'Only its owner or expqueue/manage may cancel this job.', 'forbidden' );
        if ( !$job->canCancel() )
            throw new expApiProblem( 409, 'The job has finished; it cannot be cancelled.', 'conflict' );
        expQueue::cancel( (string)$job->attribute( 'uuid' ), 'cancelled through the API' );
        $job = $job->reload() ?: $job;
        return self::answer( $job, $call );
    }

    public static function retry( array $input, expApiOperationCall $call )
    {
        $job = self::visibleJob( $input['uuid'], $call );
        if ( !$job->canRetry() || !expQueue::retry( (string)$job->attribute( 'uuid' ) ) )
            throw new expApiProblem( 409, 'Only a dead or cancelled job can run again.', 'conflict' );
        $job = $job->reload() ?: $job;
        return self::answer( $job, $call );
    }
}

}

?>
