/**
* Paste this code in your WordPress Functions.php File
 */

if ( ! defined( 'SG_GEMINI_API_KEY' ) ) {
    define( 'SG_GEMINI_API_KEY', '"Paste Gemini API Key"' );
}

/**
 * Add the "Generate Blog with AI" meta box to post edit screen.
 */
function sg_add_ai_meta_box() {
    add_meta_box(
        'sg_ai_generator_box',
        __( 'Generate Blog with AI', 'sg' ),
        'sg_render_ai_meta_box',
        'post',
        'side',
        'high'
    );
}
add_action( 'add_meta_boxes', 'sg_add_ai_meta_box' );

/**
 * Meta box HTML: topic textarea + button + status text.
 */
function sg_render_ai_meta_box( $post ) {
    $nonce = wp_create_nonce( 'sg_ai_generate' );
    ?>
    <div id="sg-ai-generator">
        <p>
            <label for="sg_ai_topic"><strong><?php esc_html_e( 'Topic / Brief', 'sg' ); ?></strong></label>
            <textarea id="sg_ai_topic" rows="3" style="width:100%;"></textarea>
        </p>
        <p>
            <button type="button" class="button button-primary" id="sg_ai_generate_btn">
                <?php esc_html_e( 'Generate Blog with AI', 'sg' ); ?>
            </button>
        </p>
        <p id="sg_ai_status" style="font-size:12px;color:#555;"></p>
        <input type="hidden" id="sg_ai_nonce" value="<?php echo esc_attr( $nonce ); ?>">
    </div>
    <?php
}

/**
 * Output inline JS on the correct admin screens (Gutenberg post editor).
 */
function sg_ai_admin_footer_js() {
    $screen = get_current_screen();
    if ( ! $screen ) {
        return;
    }

    // Only load on post editor for "post" post type.
    if ( $screen->base !== 'post' || $screen->post_type !== 'post' ) {
        return;
    }
    ?>
    <script>
    (function($){
        $(function(){

            var $btn    = $('#sg_ai_generate_btn');
            var $topic  = $('#sg_ai_topic');
            var $status = $('#sg_ai_status');
            var $nonce  = $('#sg_ai_nonce');

            if (!$btn.length) {
                return;
            }

            $btn.on('click', function(){
                var topic = $topic.val().trim();
                if (!topic) {
                    $status.text('Please enter a topic or brief first.');
                    return;
                }

                $btn.prop('disabled', true).text('Generating...');
                $status.text('Contacting AI and generating content...');

                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'sg_generate_ai_post',
                        topic: topic,
                        nonce: $nonce.val()
                    }
                })
                .done(function(response){
                    if (!response || !response.success) {
                        var msg = (
                            response && response.data && response.data.message
                        ) ? response.data.message : 'Unknown error while generating content.';
                        $status.text(msg);
                        return;
                    }

                    var data    = response.data || {};
                    var title   = data.title   || '';
                    var content = data.content || '';

                    // Apply title (Gutenberg first, fallback for Classic)
                    if (title) {
                        if (window.wp && wp.data && wp.data.dispatch) {
                            // Gutenberg editor
                            wp.data.dispatch('core/editor').editPost({ title: title });
                        } else {
                            // Classic editor title
                            $('#title').val(title);
                        }
                    }

                    // Apply content (Gutenberg first, fallback for Classic)
                    if (content) {
                        if (window.wp && wp.data && wp.data.dispatch) {
                            // Gutenberg editor
                            wp.data.dispatch('core/editor').editPost({ content: content });
                        } else {
                            // Classic editor textarea
                            var $textarea = $('#content');
                            if ($textarea.length) {
                                $textarea.val(content);
                            }
                            // TinyMCE Visual editor
                            if (typeof tinyMCE !== 'undefined') {
                                var editor = tinyMCE.get('content');
                                if (editor) {
                                    editor.setContent(content);
                                }
                            }
                        }
                    }

                    $status.text('Content generated and applied. Please review and edit before publishing.');
                })
                .fail(function(xhr){
                    var msg = 'Request failed. Please try again.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        msg = xhr.responseJSON.data.message;
                    }
                    $status.text(msg);
                })
                .always(function(){
                    $btn.prop('disabled', false).text('Generate Blog with AI');
                });
            });

        });
    })(jQuery);
    </script>
    <?php
}
add_action( 'admin_footer', 'sg_ai_admin_footer_js' );

/**
 * AJAX handler:
 * - Permission & nonce check
 * - Calls Gemini
 * - Returns JSON with title + content
 */
function sg_ajax_generate_ai_post() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
    }

    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'sg_ai_generate' ) ) {
        wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 400 );
    }

    $topic = isset( $_POST['topic'] ) ? wp_strip_all_tags( wp_unslash( $_POST['topic'] ) ) : '';
    if ( $topic === '' ) {
        wp_send_json_error( array( 'message' => 'Topic cannot be empty.' ), 400 );
    }

    if ( ! SG_GEMINI_API_KEY || SG_GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE' ) {
        wp_send_json_error( array( 'message' => 'Gemini API key is not configured.' ), 500 );
    }

    $result = sg_call_gemini_for_blog( $topic );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error(
            array( 'message' => $result->get_error_message() ),
            502
        );
    }

    wp_send_json_success( $result );
}
add_action( 'wp_ajax_sg_generate_ai_post', 'sg_ajax_generate_ai_post' );

/**
 * Call Gemini API to generate a blog post.
 *
 * We instruct Gemini to:
 *  - Use the first line as the blog title (plain text).
 *  - Return the remaining lines as HTML body for WordPress.
 *
 * @param string $topic
 * @return array|\WP_Error
 */
function sg_call_gemini_for_blog( $topic ) {

    /**
     * IMPORTANT:
     * - Older models like gemini-2.0-flash are being retired for new users.
     * - Use gemini-2.5-flash for current text / multimodal generation.
     *
     * Docs show this endpoint form:
     *   POST https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent
     */
    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';

    $prompt = sprintf(
        "You are an assistant that writes SEO-friendly blog posts for WordPress.\n\n" .
        "Write a detailed blog post about: \"%s\".\n\n" .
        "Formatting rules:\n" .
        "1) First line should be the post title (plain text, no HTML tags).\n" .
        "2) From the second line onwards, output HTML suitable for the WordPress editor (use <p>, <h2>, <ul>, <li>, etc.).\n" .
        "3) Do not include <html>, <head>, or <body> tags.\n",
        $topic
    );

    $body = array(
        'contents' => array(
            array(
                'parts' => array(
                    array(
                        'text' => $prompt,
                    ),
                ),
            ),
        ),
    );

    // Pass API key as query param (matches many official examples).
    $url = add_query_arg( 'key', SG_GEMINI_API_KEY, $endpoint );

    $response = wp_remote_post(
        $url,
        array(
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body'    => wp_json_encode( $body ),
            'timeout' => 25,
        )
    );

    if ( is_wp_error( $response ) ) {
        return new WP_Error(
            'sg_gemini_http_error',
            'Error communicating with Gemini API: ' . $response->get_error_message()
        );
    }

    $code = wp_remote_retrieve_response_code( $response );
    $raw  = wp_remote_retrieve_body( $response );

    if ( $code < 200 || $code >= 300 ) {
        return new WP_Error(
            'sg_gemini_bad_status',
            'Gemini API returned HTTP ' . $code . ' body: ' . $raw
        );
    }

    $data = json_decode( $raw, true );
    if ( json_last_error() !== JSON_ERROR_NONE ) {
        return new WP_Error(
            'sg_gemini_parse_error',
            'Unable to parse Gemini response.'
        );
    }

    // Expected: candidates[0].content.parts[0].text
    $text = '';
    if ( isset( $data['candidates'][0]['content']['parts'][0]['text'] ) ) {
        $text = $data['candidates'][0]['content']['parts'][0]['text'];
    }

    if ( ! $text ) {
        return new WP_Error(
            'sg_gemini_empty',
            'Gemini response did not contain any text.'
        );
    }

    // First line => title, rest => content.
    $lines   = preg_split( "/\r\n|\n|\r/", $text );
    $title   = trim( array_shift( $lines ) );
    $content = trim( implode( "\n", $lines ) );

    if ( $title === '' ) {
        $title = 'Generated Post: ' . wp_trim_words( $topic, 6, '…' );
    }

    return array(
        'title'   => $title,
        'content' => $content,
    );
}
