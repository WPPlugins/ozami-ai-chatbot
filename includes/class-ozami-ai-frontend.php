<?php
/**
 * Front-end chat widget and privacy policy text.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front end.
 */
class Ozami_AI_Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
	}

	/**
	 * Load the chat bubble.
	 */
	public static function enqueue() {
		$s = ozami_ai_settings();
		/**
		 * Filter whether the chat bubble shows on the current page.
		 *
		 * @param bool $show Show widget.
		 */
		$show = apply_filters( 'ozami_ai_show_widget', ! empty( $s['enabled'] ) && ozami_ai_is_live() );
		if ( ! $show ) {
			return;
		}
		wp_enqueue_script( 'ozami-ai-widget', OZAMI_AI_URL . 'assets/chat-widget.js', array(), ozami_ai_asset_version( 'assets/chat-widget.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );

		// The Ozami logo and the "Powered by" link are separate switches and appear only when the site owner turned them on.
		$brand  = ! empty( $s['show_branding'] );
		$logo   = ! empty( $s['show_logo'] );
		$config = array(
			'rest'          => esc_url_raw( rest_url( 'ozami-ai/v1/' ) ),
			'botName'       => $s['bot_name'],
			'welcome'       => $s['welcome'],
			'color'         => $s['color'],
			'position'      => 'left' === $s['position'] ? 'left' : 'right',
			'privacyNotice' => $s['privacy_notice'],
			'privacyUrl'    => get_privacy_policy_url(),
			'starters'      => array_slice( array_values( array_filter( array_map( 'trim', explode( "\n", (string) $s['starters'] ) ) ) ), 0, ozami_ai_starter_limit() ),
			'feedback'      => Ozami_AI_Insights::enabled(),
			'siteHost'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ), // Only links to this site are clickable in chat.
						'logo'          => $logo ? ozami_ai_brand_logo_url() : '',
			'brandUrl'      => $brand ? 'https://ozami.com.au/' : '',
			'i18n'          => array(
				'open'        => __( 'Open chat', 'ozami-ai-chatbot' ),
				'close'       => __( 'Close', 'ozami-ai-chatbot' ),
				'placeholder' => __( 'Type your question...', 'ozami-ai-chatbot' ),
				'send'        => __( 'Send', 'ozami-ai-chatbot' ),
				'helpful'     => __( 'Helpful', 'ozami-ai-chatbot' ),
				'notHelpful'  => __( 'Not helpful', 'ozami-ai-chatbot' ),
				'rated'       => __( 'Thanks for your feedback', 'ozami-ai-chatbot' ),
				'typing'      => __( 'Typing...', 'ozami-ai-chatbot' ),
				'newChat'     => __( 'New chat', 'ozami-ai-chatbot' ),
				'endChat'     => __( 'End this chat and start over?', 'ozami-ai-chatbot' ),
				'yes'         => __( 'Yes', 'ozami-ai-chatbot' ),
				'no'          => __( 'No', 'ozami-ai-chatbot' ),
				'talkHuman'   => __( 'Talk to our team', 'ozami-ai-chatbot' ),
				'wantHuman'   => __( "I'd like to talk to your team.", 'ozami-ai-chatbot' ),
				'unavailable' => __( 'Our assistant isn’t available right now. Leave your details and we’ll email you.', 'ozami-ai-chatbot' ),
				'noAnswer'    => __( "I couldn’t find an answer to that on our website. Leave your details and we’ll email you.", 'ozami-ai-chatbot' ),
				'netError'    => __( "Sorry, I'm having trouble connecting. Please try again.", 'ozami-ai-chatbot' ),
				'genError'    => __( 'Sorry, something went wrong. Please try again.', 'ozami-ai-chatbot' ),
				'formTitle'   => __( 'Contact our team', 'ozami-ai-chatbot' ),
				'name'        => __( 'Your name *', 'ozami-ai-chatbot' ),
				'email'       => __( 'Your email *', 'ozami-ai-chatbot' ),
				'phone'       => __( 'Phone (optional)', 'ozami-ai-chatbot' ),
				'requirement' => __( 'Your requirement *', 'ozami-ai-chatbot' ),
				'submit'      => __( 'Send to support', 'ozami-ai-chatbot' ),
				'sending'     => __( 'Sending...', 'ozami-ai-chatbot' ),
				/* translators: 1: visitor name, 2: visitor email */
				'thanks'      => __( 'Thanks, %1$s! We’ve got your message and will reply to %2$s soon.', 'ozami-ai-chatbot' ),
				'sendFailed'  => __( 'Could not send. Please try again.', 'ozami-ai-chatbot' ),
				'privacy'     => __( 'Privacy policy', 'ozami-ai-chatbot' ),
				'poweredBy'   => __( 'Powered by Ozami', 'ozami-ai-chatbot' ),
			),
		);
		/**
		 * Filter the widget configuration.
		 *
		 * @param array $config Config.
		 */
		wp_localize_script( 'ozami-ai-widget', 'OzamiAI', apply_filters( 'ozami_ai_widget_config', $config ) );
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy).
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'This website uses an AI chatbot. When you send a message, the text of your message (and recent messages in the same chat) is sent to the AI service chosen by the site owner (Anthropic Claude, OpenAI ChatGPT or Google Gemini) to find the relevant website content and generate a reply, and, with Claude, optionally to Voyage AI to search our website content. Messages are not used to identify you.', 'ozami-ai-chatbot' ) . '</p>'
			. '<p>' . esc_html__( "So the conversation is not lost when you refresh the page or move to another page, the chat is kept in your browser's session storage. It is removed when you close the browser tab or choose New chat, and it is not sent anywhere except as described here.", 'ozami-ai-chatbot' ) . '</p>'
			. '<p>' . esc_html__( 'The text of questions asked in the chat is kept on this website for up to 90 days, without your name, email address or IP address, so the site owner can see what visitors ask and improve the answers. If you rate an answer with thumbs up or down, that rating is stored with the question. The site owner can turn this off or delete the list at any time.', 'ozami-ai-chatbot' ) . '</p>'
			. '<p>' . esc_html__( 'If the chatbot cannot answer and you fill in the contact form, we store your name, email address, optional phone number, your request, the chat transcript and the page address on this website, and email them to our support team so we can reply to you.', 'ozami-ai-chatbot' ) . '</p>'
			. '<p>' . esc_html__( 'Anthropic privacy policy:', 'ozami-ai-chatbot' ) . ' https://www.anthropic.com/legal/privacy<br>'
			. esc_html__( 'OpenAI privacy policy:', 'ozami-ai-chatbot' ) . ' https://openai.com/policies/privacy-policy/<br>'
			. esc_html__( 'Google privacy policy:', 'ozami-ai-chatbot' ) . ' https://policies.google.com/privacy<br>'
			. esc_html__( 'Voyage AI privacy policy:', 'ozami-ai-chatbot' ) . ' https://www.voyageai.com/privacy</p>';
		wp_add_privacy_policy_content( 'Ozami AI Chatbot', wp_kses_post( $content ) );
	}
}
