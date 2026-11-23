<?php
/**
 * Tests for query.php - in-world search (OpenSimSearch directory queries)
 *
 * Expected result: each query answers an XML-RPC response with success true,
 * never an HTTP error, a PHP error or an XML-RPC fault.
 */

require_once __DIR__ . '/OpenSimHelpersTestCase.php';

class QueryTest extends OpenSimHelpersTestCase
{
    /**
     * Send a directory query the way the simulator's OpenSimSearch module does.
     */
    private function directoryQuery( $method, $text = '' ) {
        $script = 'query.php?gk=' . rawurlencode( self::$gatekeeperUrl );
        $response = $this->sendXmlRpcRequest( $script, $method, array( array(
            'text'        => $text,
            'flags'       => 1024,
            'query_start' => 0,
            'category'    => -1,
            'sim_name'    => '',
            'query_id'    => '00000000-0000-0000-0000-000000000001',
            'agent_id'    => '00000000-0000-0000-0000-000000000000',
        ) ) );

        $status = $response['headers'][0] ?? 'No headers';
        $this->assertStringContains( '200', $status, "$method should answer HTTP 200 ({$response['url']})" );
        $this->assertStringNotContains( 'Fatal error', $response['body'], "$method should not raise a PHP fatal error" );

        $decoded = $this->assertValidXmlRpcResponse( $response, $method );
        $this->assertFalse( is_array( $decoded ) && xmlrpc_is_fault( $decoded ), "$method should not return an XML-RPC fault" );
        $this->assertTrue( (bool) ( $decoded['success'] ?? false ), "$method should return success" );
        $this->assertIsArray( $decoded['data'] ?? null, "$method should return a data list" );

        return $decoded;
    }

    public function testPlacesQueryAnswers() {
        $this->directoryQuery( 'dir_places_query', 'welcome' );
    }

    public function testPlacesQueryWithoutTextAnswers() {
        $this->directoryQuery( 'dir_places_query', '' );
    }

    public function testPopularQueryAnswers() {
        $this->directoryQuery( 'dir_popular_query' );
    }
}
