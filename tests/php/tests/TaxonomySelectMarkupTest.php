<?php
/**
 * The child-category select keeps its field settings inside a quoted
 * data-taxonomy attribute (new helper and classic renderer).
 *
 * @package WP_User_Frontend
 */

class TaxonomySelectMarkupTest extends WP_UnitTestCase {

    private function attr() {
        return [
            'name'         => 'category',
            'form_id'      => 1,
            'required'     => 'no',
            'exclude_type' => 'exclude',
            'exclude'      => '',
            'orderby'      => 'name x onmouseover=alert(1)',
            'order'        => 'ASC',
        ];
    }

    private function assert_quoted( $html ) {
        $this->assertMatchesRegularExpression( '/<span data-taxonomy="\{[^"]*\}"><\/span>/', $html );
        $this->assertStringNotContainsString( ' onmouseover=alert', preg_replace( '/data-taxonomy="[^"]*"/', '', $html ) );
    }

    public function test_new_helper_quotes_the_attribute() {
        ob_start();
        taxnomy_select( '', $this->attr() );
        $this->assert_quoted( ob_get_clean() );
    }

    public function test_classic_renderer_quotes_the_attribute() {
        $render = $this->getMockBuilder( \WeDevs\Wpuf\Legacy\Frontend\Render_Form::class )->disableOriginalConstructor()->setMethods( null )->getMock();

        ob_start();
        $render->taxnomy_select( '', $this->attr() );
        $this->assert_quoted( ob_get_clean() );
    }
}
