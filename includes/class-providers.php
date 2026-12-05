<?php
/**
 * Complete Multi-Provider Registry (Free & Paid AI, Web Research, and Image APIs).
 * Strict Rule: Any API requiring a key is executed ONLY when its API key field is non-empty.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Providers {

	/**
	 * Return full catalog of all supported services with API key links, quality notes, and pricing info.
	 */
	public static function get_catalog( string $lang = 'uk' ): array {
		$is_uk = ( 'uk' === $lang );

		return array(
			'ai_text'  => array(
				array(
					'id'          => 'gemini',
					'name'        => 'Google Gemini (2.5 Flash / 2.5 Pro)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний тариф + Платний' : 'Free Tier + Paid',
					'api_url'     => 'https://aistudio.google.com/apikey',
					'quality'     => $is_uk ? 'Висока (9/10). Відмінна українська та англійська мови, підтримка Vision-перевірки фото.' : 'High (9/10). Strong editorial Ukrainian & English plus Vision image scoring.',
					'pricing'     => $is_uk ? 'Безкоштовно до лімітів Google AI Studio; платний тариф ~$0.15–$1.25 / 1M токенів.' : 'Free tier in Google AI Studio; paid pay-as-you-go from ~$0.15–$1.25 / 1M tokens.',
					'placeholder' => 'AIzaSy...',
				),
				array(
					'id'          => 'anthropic',
					'name'        => 'Anthropic Claude (Sonnet 4 / Haiku 3.5)',
					'tier'        => 'paid',
					'tier_label'  => $is_uk ? 'Платний' : 'Paid',
					'api_url'     => 'https://console.anthropic.com/settings/keys',
					'quality'     => $is_uk ? 'Найвища (10/10). Найбільш природний журналістський стиль без машинних штампів і висока унікальність рерайту.' : 'Best-in-class (10/10). Natural human editorial prose and deep paraphrasing.',
					'pricing'     => $is_uk ? 'Платний (prepaid): Haiku ~$0.80/1M, Sonnet ~$3/1M токенів.' : 'Paid prepaid: Haiku ~$0.80/1M, Sonnet ~$3/1M tokens.',
					'placeholder' => 'sk-ant-...',
				),
				array(
					'id'          => 'openai',
					'name'        => 'OpenAI (GPT-4.1 / GPT-4o / GPT-4o-mini)',
					'tier'        => 'paid',
					'tier_label'  => $is_uk ? 'Платний' : 'Paid',
					'api_url'     => 'https://platform.openai.com/api-keys',
					'quality'     => $is_uk ? 'Висока (9/10). Стабільна структура статей, точна робота з фактами та Vision-аналіз.' : 'High (9/10). Reliable JSON/HTML structure, factual precision, Vision checks.',
					'pricing'     => $is_uk ? 'Платний (prepaid): GPT-4o-mini ~$0.15/1M, GPT-4.1 ~$2.00/1M токенів.' : 'Paid prepaid: GPT-4o-mini ~$0.15/1M, GPT-4.1 ~$2.00/1M tokens.',
					'placeholder' => 'sk-proj-...',
				),
				array(
					'id'          => 'perplexity',
					'name'        => 'Perplexity Sonar (Sonar / Sonar Pro)',
					'tier'        => 'paid',
					'tier_label'  => $is_uk ? 'Платний (з живим пошуком)' : 'Paid (Live Web Search)',
					'api_url'     => 'https://www.perplexity.ai/settings/api',
					'quality'     => $is_uk ? 'Дуже висока для фактів (9/10). Вбудований онлайн-пошук ідеально знаходить реальні підприємства за назвою й адресою.' : 'Very high factual accuracy (9/10). Built-in live web search ideal for company lookup.',
					'pricing'     => $is_uk ? 'Платний: ~$1/1M токенів + плата за пошуковий запит ($5 бонусу з Pro).' : 'Paid: ~$1/1M tokens + per-request search fee.',
					'placeholder' => 'pplx-...',
				),
				array(
					'id'          => 'groq',
					'name'        => 'Groq Cloud (Llama 3.3 70B / Qwen)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний тариф + Платний' : 'Free Tier + Paid',
					'api_url'     => 'https://console.groq.com/keys',
					'quality'     => $is_uk ? 'Середньо-висока (7.5/10). Надшвидка генерація, добре підходить для первинного аналізу та другого проходу рерайту.' : 'Good (7.5/10). Ultra-fast inference ideal for rapid multi-pass paraphrasing.',
					'pricing'     => $is_uk ? 'Безкоштовний тариф із добовими лімітами; платний ~$0.59/1M токенів.' : 'Free developer tier with daily rate limits; paid ~$0.59/1M tokens.',
					'placeholder' => 'gsk_...',
				),
				array(
					'id'          => 'openrouter',
					'name'        => 'OpenRouter (Free :free моделі + 100+ платних)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовні моделі + Платний' : 'Free Models + Paid',
					'api_url'     => 'https://openrouter.ai/keys',
					'quality'     => $is_uk ? 'Гнучка (7–9.5/10). Можна використовувати безкоштовні моделі DeepSeek/Qwen/Llama або топові платні через один ключ.' : 'Flexible (7–9.5/10). Access free community models or top commercial models via one key.',
					'pricing'     => $is_uk ? 'Моделі з суфіксом :free — $0; платні — за тарифами провайдерів без націнки.' : ':free models cost $0; paid models billed per provider rate.',
					'placeholder' => 'sk-or-v1-...',
				),
				array(
					'id'          => 'deepseek',
					'name'        => 'DeepSeek (DeepSeek-V3 / Reasoner)',
					'tier'        => 'paid',
					'tier_label'  => $is_uk ? 'Платний (ультрабюджетний)' : 'Paid (Ultra-low cost)',
					'api_url'     => 'https://platform.deepseek.com/api_keys',
					'quality'     => $is_uk ? 'Висока (8.5/10). Сильна аналітика та логічна побудова тексту.' : 'High (8.5/10). Strong analytical structure and coherent long-form drafts.',
					'pricing'     => $is_uk ? 'Наддешевий платний API: ~$0.27 / 1M вхідних токенів.' : 'Extremely affordable paid API: ~$0.27 / 1M input tokens.',
					'placeholder' => 'sk-...',
				),
				array(
					'id'          => 'mistral',
					'name'        => 'Mistral AI (Mistral Large / Small)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний Experiment + Платний' : 'Free Tier + Paid',
					'api_url'     => 'https://console.mistral.ai/api-keys/',
					'quality'     => $is_uk ? 'Добра (8/10). Грамотна європейська стилістика та структурований HTML.' : 'Good (8/10). Clean European multilingual style and reliable formatting.',
					'pricing'     => $is_uk ? 'Безкоштовний план Experiment (з лімітами); платний від ~$0.20/1M токенів.' : 'Free Experiment plan with rate limits; paid from ~$0.20/1M tokens.',
					'placeholder' => 'mistral_...',
				),
				array(
					'id'          => 'cohere',
					'name'        => 'Cohere (Command A / Command R+)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний Trial + Платний' : 'Free Trial + Paid',
					'api_url'     => 'https://dashboard.cohere.com/api-keys',
					'quality'     => $is_uk ? 'Добра (8/10). Спеціалізується на синтезі фактів без вигадок (RAG).' : 'Good (8/10). Built for grounded factual synthesis.',
					'pricing'     => $is_uk ? 'Безкоштовний Trial-ключ (до 1000 запитів/міс); платний ~$2.50/1M токенів.' : 'Free trial key (rate-limited); paid ~$2.50/1M tokens.',
					'placeholder' => 'cohere_...',
				),
				array(
					'id'          => 'huggingface',
					'name'        => 'Hugging Face Inference API',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний тариф + PRO' : 'Free Tier + PRO',
					'api_url'     => 'https://huggingface.co/settings/tokens',
					'quality'     => $is_uk ? 'Базова/Середня (6.5/10). Резервний варіант на базі open-source моделей Qwen/Mistral.' : 'Basic/Medium (6.5/10). Open-source fallback via Qwen/Mistral endpoints.',
					'pricing'     => $is_uk ? 'Безкоштовно з лімітом кредитів щомісяця або $9/міс PRO.' : 'Free monthly serverless quota or $9/mo PRO.',
					'placeholder' => 'hf_...',
				),
			),
			'research' => array(
				array(
					'id'          => 'osm_nominatim',
					'name'        => 'OpenStreetMap Nominatim + Overpass',
					'tier'        => 'free_no_key',
					'tier_label'  => $is_uk ? '100% Безкоштовно (без ключа)' : '100% Free (No Key)',
					'api_url'     => 'https://nominatim.openstreetmap.org/',
					'quality'     => $is_uk ? 'Точна геопривʼязка підприємств за назвою й адресою (місто, вулиця, сайт, галузь).' : 'Accurate enterprise geocoding by name & address (city, website, industry tags).',
					'pricing'     => $is_uk ? 'Безкоштовно (вмикається перемикачем у налаштуваннях).' : 'Free (toggleable in settings).',
					'no_key'      => true,
				),
				array(
					'id'          => 'wikipedia',
					'name'        => 'Wikipedia & Wikidata API',
					'tier'        => 'free_no_key',
					'tier_label'  => $is_uk ? '100% Безкоштовно (без ключа)' : '100% Free (No Key)',
					'api_url'     => 'https://uk.wikipedia.org/w/api.php',
					'quality'     => $is_uk ? 'Перевірені енциклопедичні факти про компанії, історію, галузі та події.' : 'Verified encyclopedic facts on companies, industries, and topics.',
					'pricing'     => $is_uk ? 'Безкоштовно (без API-ключа).' : 'Free (no API key required).',
					'no_key'      => true,
				),
				array(
					'id'          => 'serper',
					'name'        => 'Serper.dev (Google Search, Places & Images API)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? '2,500 безкоштовних запитів + Платний' : '2,500 Free Queries + Paid',
					'api_url'     => 'https://serper.dev/',
					'quality'     => $is_uk ? 'Топова (10/10). Дає реальну видачу Google, картки компаній та справжні фото конкретних заводів і брендів.' : 'Top-tier (10/10). Real Google SERP, company profiles, and exact enterprise photos.',
					'pricing'     => $is_uk ? '2,500 запитів безкоштовно при старті; далі від $0.30 / 1,000 запитів.' : '2,500 free starter queries; paid from $0.30 / 1,000 queries.',
					'placeholder' => 'serper_api_key...',
				),
				array(
					'id'          => 'tavily',
					'name'        => 'Tavily AI Search API',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? '1,000 запитів/міс безкоштовно + Платний' : '1,000 Free/mo + Paid',
					'api_url'     => 'https://app.tavily.com/',
					'quality'     => $is_uk ? 'Дуже висока (9/10). Повертає очищений текст статей та офіційних сайтів компаній для глибокого рерайту.' : 'Very High (9/10). Returns clean extracted web page content for deep synthesis.',
					'pricing'     => $is_uk ? '1,000 запитів/місяць безкоштовно; далі $30/міс або pay-as-you-go.' : '1,000 searches/mo free; paid plans from $30/mo.',
					'placeholder' => 'tvly-...',
				),
				array(
					'id'          => 'serpapi',
					'name'        => 'SerpApi (Google Search + Maps)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? '100 запитів/міс безкоштовно + Платний' : '100 Free/mo + Paid',
					'api_url'     => 'https://serpapi.com/manage-api-key',
					'quality'     => $is_uk ? 'Висока (9/10). Пошук Google Maps, відгуки та локальні фото бізнесів.' : 'High (9/10). Google Maps & local business verification.',
					'pricing'     => $is_uk ? '100 запитів/міс безкоштовно; платні пакети від $50/міс.' : '100 searches/mo free; paid from $50/mo.',
					'placeholder' => 'serpapi_key...',
				),
				array(
					'id'          => 'google_places',
					'name'        => 'Google Places API (New)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? 'Безкоштовний кредит $200/міс + Платний' : '$200/mo Free Credit + Paid',
					'api_url'     => 'https://console.cloud.google.com/apis/library/places-backend.googleapis.com',
					'quality'     => $is_uk ? 'Еталонна (10/10) для підприємств: точна адреса, тип бізнесу, реальні фото обʼєкта.' : 'Gold standard (10/10) for businesses: exact address, category, verified photos.',
					'pricing'     => $is_uk ? 'Щомісячний безкоштовний ліміт Google Cloud, далі $17–$32 / 1,000 запитів.' : 'Free monthly Google Cloud tier, then $17–$32 / 1,000 calls.',
					'placeholder' => 'AIzaSy...',
				),
				array(
					'id'          => 'google_cse_key',
					'name'        => 'Google Custom Search JSON API (Key + CX)',
					'tier'        => 'free_and_paid',
					'tier_label'  => $is_uk ? '100 запитів/день безкоштовно + Платний' : '100 Free/day + Paid',
					'api_url'     => 'https://developers.google.com/custom-search/v1/overview',
					'quality'     => $is_uk ? 'Висока (9/10). Офіційний пошук вебсторінок і зображень Google.' : 'High (9/10). Official Google Web & Image Search.',
					'pricing'     => $is_uk ? '100 запитів/день безкоштовно; далі $5 / 1,000 запитів.' : '100 queries/day free; $5 / 1,000 queries after.',
					'placeholder' => 'AIzaSy...',
					'extra_field' => 'google_cse_cx',
					'extra_label' => 'Search Engine ID (CX)',
				),
			),
			'images'   => array(
				array(
					'id'          => 'wikimedia',
					'name'        => 'Wikimedia Commons API',
					'tier'        => 'free_no_key',
					'tier_label'  => $is_uk ? '100% Безкоштовно (без ключа)' : '100% Free (No Key)',
					'api_url'     => 'https://commons.wikimedia.org/w/api.php',
					'quality'     => $is_uk ? 'Реальні задокументовані фото українських та світових заводів, міст і підприємств.' : 'Real documented photography of enterprises, factories, and landmarks.',
					'pricing'     => $is_uk ? 'Безкоштовно (без API-ключа).' : 'Free (no API key required).',
					'no_key'      => true,
				),
				array(
					'id'          => 'openverse',
					'name'        => 'Openverse (WordPress CC Image Search)',
					'tier'        => 'free_no_key',
					'tier_label'  => $is_uk ? '100% Безкоштовно (без ключа)' : '100% Free (No Key)',
					'api_url'     => 'https://api.openverse.org/',
					'quality'     => $is_uk ? 'Середня (7/10). Ліцензійні фото Creative Commons із фільтром релевантності.' : 'Medium (7/10). Creative Commons imagery filtered by strict relevance.',
					'pricing'     => $is_uk ? 'Безкоштовно.' : 'Free.',
					'no_key'      => true,
				),
				array(
					'id'          => 'pexels',
					'name'        => 'Pexels API',
					'tier'        => 'free_key',
					'tier_label'  => $is_uk ? 'Безкоштовно (потрібен ключ)' : 'Free (Key Required)',
					'api_url'     => 'https://www.pexels.com/api/',
					'quality'     => $is_uk ? 'Висока для тематичних статей (8.5/10). Професійні редакційні фото бізнесу, ІТ, виробництва.' : 'High for editorial topics (8.5/10). Clean business, IT, and industrial stock.',
					'pricing'     => $is_uk ? 'Безкоштовно (до 200 запитів/год, 20,000/міс).' : 'Free (200 req/hr, 20,000/mo).',
					'placeholder' => 'pexels_api_key...',
				),
				array(
					'id'          => 'unsplash',
					'name'        => 'Unsplash Developers API',
					'tier'        => 'free_key',
					'tier_label'  => $is_uk ? 'Безкоштовно (потрібен ключ)' : 'Free (Key Required)',
					'api_url'     => 'https://unsplash.com/developers',
					'quality'     => $is_uk ? 'Висока естетика (9/10). Для загальних тем (технології, історії успіху), але не знає локальних брендів.' : 'High editorial quality (9/10) for broad themes; not suitable for local brands alone.',
					'pricing'     => $is_uk ? 'Безкоштовно (50 req/год Demo, 5,000 req/год Production).' : 'Free (50 req/hr Demo, 5,000 req/hr Production).',
					'placeholder' => 'unsplash_access_key...',
				),
				array(
					'id'          => 'pixabay',
					'name'        => 'Pixabay API',
					'tier'        => 'free_key',
					'tier_label'  => $is_uk ? 'Безкоштовно (потрібен ключ)' : 'Free (Key Required)',
					'api_url'     => 'https://pixabay.com/api/docs/',
					'quality'     => $is_uk ? 'Середня (7/10). Велика база фото, обовʼязково фільтрується нашим анти-спам модулем.' : 'Medium (7/10). Broad archive filtered by our strict relevance gate.',
					'pricing'     => $is_uk ? 'Безкоштовно (100 запитів/хв).' : 'Free (100 req/min).',
					'placeholder' => 'pixabay_api_key...',
				),
				array(
					'id'          => 'fal_ai',
					'name'        => 'Fal.ai (Flux Pro / Schnell AI Images)',
					'tier'        => 'paid',
					'tier_label'  => $is_uk ? 'Платний (AI-генерація фото)' : 'Paid (AI Image Generation)',
					'api_url'     => 'https://fal.ai/dashboard/keys',
					'quality'     => $is_uk ? 'Висока (9/10). Резервна AI-генерація точно під тему, якщо реальних фото в мережі замало.' : 'High (9/10). On-topic AI image fallback when stock/real photos are scarce.',
					'pricing'     => $is_uk ? 'Платний: від $0.003–$0.04 за зображення.' : 'Paid: ~$0.003–$0.04 per image.',
					'placeholder' => 'fal_key...',
				),
			),
		);
	}

	/**
	 * Check whether an API key is filled in (non-empty) for a given provider ID.
	 */
	public static function is_key_filled( string $provider_id ): bool {
		$settings = snp_get_settings();
		$keys     = $settings['api_keys'];

		return ! empty( $keys[ $provider_id ] ) && is_string( $keys[ $provider_id ] ) && '' !== trim( $keys[ $provider_id ] );
	}

	/**
	 * Return trimmed API key or empty string.
	 */
	public static function get_key( string $provider_id ): string {
		$settings = snp_get_settings();
		if ( empty( $settings['api_keys'][ $provider_id ] ) ) {
			return '';
		}
		return trim( (string) $settings['api_keys'][ $provider_id ] );
	}

	/**
	 * Return ordered list of configured (filled) AI text providers.
	 */
	public static function get_active_ai_providers(): array {
		$priority = array( 'anthropic', 'gemini', 'openai', 'perplexity', 'deepseek', 'openrouter', 'groq', 'mistral', 'cohere', 'huggingface' );
		$active   = array();

		foreach ( $priority as $id ) {
			if ( self::is_key_filled( $id ) ) {
				$active[] = $id;
			}
		}

		return $active;
	}

	/**
	 * Unified completion request across any configured provider.
	 *
	 * @return array|WP_Error ['provider' => string, 'text' => string]
	 */
	public static function generate_text( string $system_prompt, string $user_prompt, ?string $preferred_provider = null ) {
		$active = self::get_active_ai_providers();

		if ( empty( $active ) ) {
			return new WP_Error(
				'snp_no_ai_keys',
				'Жоден API-ключ генерації тексту не заповнений. Заповніть хоча б одне поле (наприклад, безкоштовний ключ Google Gemini або Groq).'
			);
		}

		if ( $preferred_provider && in_array( $preferred_provider, $active, true ) ) {
			$active = array_unique( array_merge( array( $preferred_provider ), $active ) );
		}

		$last_error = null;
		foreach ( $active as $provider_id ) {
			$result = self::call_provider( $provider_id, $system_prompt, $user_prompt );
			if ( ! is_wp_error( $result ) && '' !== trim( $result ) ) {
				return array(
					'provider' => $provider_id,
					'text'     => $result,
				);
			}
			$last_error = is_wp_error( $result ) ? $result : new WP_Error( 'snp_empty', 'Empty response from ' . $provider_id );
		}

		return $last_error ?: new WP_Error( 'snp_ai_failed', 'All configured AI providers failed.' );
	}

	/**
	 * Dispatch HTTP request to the specific provider's official endpoint.
	 */
	private static function call_provider( string $provider_id, string $system_prompt, string $user_prompt ) {
		$key = self::get_key( $provider_id );
		if ( '' === $key ) {
			return new WP_Error( 'snp_missing_key', 'Missing API key for ' . $provider_id );
		}

		if ( 'gemini' === $provider_id ) {
			$url  = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . rawurlencode( $key );
			$body = array(
				'systemInstruction' => array( 'parts' => array( array( 'text' => $system_prompt ) ) ),
				'contents'          => array( array( 'parts' => array( array( 'text' => $user_prompt ) ) ) ),
				'generationConfig'  => array( 'temperature' => 0.65 ),
			);
			$res = wp_remote_post(
				$url,
				array(
					'timeout' => 45,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $body ),
				)
			);
			return self::extract_json_path( $res, array( 'candidates', 0, 'content', 'parts', 0, 'text' ) );
		}

		if ( 'anthropic' === $provider_id ) {
			$res = wp_remote_post(
				'https://api.anthropic.com/v1/messages',
				array(
					'timeout' => 45,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $key,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => 'claude-sonnet-4-20250514',
							'max_tokens' => 4096,
							'system'     => $system_prompt,
							'messages'   => array( array( 'role' => 'user', 'content' => $user_prompt ) ),
						)
					),
				)
			);
			return self::extract_json_path( $res, array( 'content', 0, 'text' ) );
		}

		if ( 'cohere' === $provider_id ) {
			$res = wp_remote_post(
				'https://api.cohere.com/v2/chat',
				array(
					'timeout' => 45,
					'headers' => array(
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $key,
					),
					'body'    => wp_json_encode(
						array(
							'model'    => 'command-a-03-2025',
							'messages' => array(
								array( 'role' => 'system', 'content' => $system_prompt ),
								array( 'role' => 'user', 'content' => $user_prompt ),
							),
						)
					),
				)
			);
			return self::extract_json_path( $res, array( 'message', 'content', 0, 'text' ) );
		}

		if ( 'huggingface' === $provider_id ) {
			$res = wp_remote_post(
				'https://router.huggingface.co/v1/chat/completions',
				array(
					'timeout' => 45,
					'headers' => array(
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $key,
					),
					'body'    => wp_json_encode(
						array(
							'model'    => 'Qwen/Qwen2.5-72B-Instruct',
							'messages' => array(
								array( 'role' => 'system', 'content' => $system_prompt ),
								array( 'role' => 'user', 'content' => $user_prompt ),
							),
						)
					),
				)
			);
			return self::extract_json_path( $res, array( 'choices', 0, 'message', 'content' ) );
		}

		// OpenAI-compatible endpoints: openai, perplexity, groq, openrouter, deepseek, mistral.
		$endpoints = array(
			'openai'     => array( 'https://api.openai.com/v1/chat/completions', 'gpt-4.1-mini' ),
			'perplexity' => array( 'https://api.perplexity.ai/chat/completions', 'sonar' ),
			'groq'       => array( 'https://api.groq.com/openai/v1/chat/completions', 'llama-3.3-70b-versatile' ),
			'openrouter' => array( 'https://openrouter.ai/api/v1/chat/completions', 'deepseek/deepseek-chat-v3-0324:free' ),
			'deepseek'   => array( 'https://api.deepseek.com/chat/completions', 'deepseek-chat' ),
			'mistral'    => array( 'https://api.mistral.ai/v1/chat/completions', 'mistral-small-latest' ),
		);

		if ( ! isset( $endpoints[ $provider_id ] ) ) {
			return new WP_Error( 'snp_unknown_provider', 'Unsupported provider: ' . $provider_id );
		}

		list( $endpoint, $model ) = $endpoints[ $provider_id ];

		$res = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $key,
				),
				'body'    => wp_json_encode(
					array(
						'model'       => $model,
						'temperature' => 0.7,
						'messages'    => array(
							array( 'role' => 'system', 'content' => $system_prompt ),
							array( 'role' => 'user', 'content' => $user_prompt ),
						),
					)
				),
			)
		);

		return self::extract_json_path( $res, array( 'choices', 0, 'message', 'content' ) );
	}

	/**
	 * Safely extract nested response value from wp_remote_post result.
	 */
	private static function extract_json_path( $response, array $path ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $json ) ) {
			$msg = isset( $json['error']['message'] ) ? $json['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'snp_provider_http_' . $code, (string) $msg );
		}

		$cursor = $json;
		foreach ( $path as $segment ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
				return new WP_Error( 'snp_unexpected_payload', 'Unexpected API response format.' );
			}
			$cursor = $cursor[ $segment ];
		}

		return is_string( $cursor ) ? trim( $cursor ) : '';
	}

	/**
	 * Verify whether a single API key is valid, expired/quota-exhausted, or invalid.
	 *
	 * @param string      $provider_id Provider slug from catalog.
	 * @param string|null $override_key Optional unsaved key to test directly.
	 * @param string|null $extra_val    Optional secondary field (e.g. google_cse_cx).
	 * @return array ['provider_id', 'status', 'http_code', 'message', 'latency_ms']
	 */
	public static function verify_api_key( string $provider_id, ?string $override_key = null, ?string $extra_val = null ): array {
		$key = null !== $override_key ? trim( $override_key ) : self::get_key( $provider_id );
		if ( '' === $key ) {
			return array(
				'provider_id' => $provider_id,
				'status'      => 'empty',
				'http_code'   => 0,
				'message'     => 'Ключ не заповнено (сервіс вимкнено).',
				'latency_ms'  => 0,
			);
		}

		$started = microtime( true );
		$res     = null;

		switch ( $provider_id ) {
			case 'gemini':
				$res = wp_remote_get(
					'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1&key=' . rawurlencode( $key ),
					array( 'timeout' => 15 )
				);
				break;

			case 'anthropic':
				$res = wp_remote_get(
					'https://api.anthropic.com/v1/models',
					array(
						'timeout' => 15,
						'headers' => array(
							'x-api-key'         => $key,
							'anthropic-version' => '2023-06-01',
						),
					)
				);
				break;

			case 'openai':
				$res = wp_remote_get(
					'https://api.openai.com/v1/models',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'groq':
				$res = wp_remote_get(
					'https://api.groq.com/openai/v1/models',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'openrouter':
				$res = wp_remote_get(
					'https://openrouter.ai/api/v1/auth/key',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'deepseek':
				$res = wp_remote_get(
					'https://api.deepseek.com/user/balance',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'mistral':
				$res = wp_remote_get(
					'https://api.mistral.ai/v1/models',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'cohere':
				$res = wp_remote_get(
					'https://api.cohere.com/v1/models',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'huggingface':
				$res = wp_remote_get(
					'https://huggingface.co/api/whoami-v2',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;

			case 'perplexity':
				$res = wp_remote_post(
					'https://api.perplexity.ai/chat/completions',
					array(
						'timeout' => 18,
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $key,
						),
						'body'    => wp_json_encode(
							array(
								'model'      => 'sonar',
								'max_tokens' => 1,
								'messages'   => array( array( 'role' => 'user', 'content' => 'ok' ) ),
							)
						),
					)
				);
				break;

			case 'serper':
				$res = wp_remote_post(
					'https://google.serper.dev/search',
					array(
						'timeout' => 15,
						'headers' => array(
							'X-API-KEY'    => $key,
							'Content-Type' => 'application/json',
						),
						'body'    => wp_json_encode( array( 'q' => 'test', 'num' => 1 ) ),
					)
				);
				break;

			case 'tavily':
				$res = wp_remote_post(
					'https://api.tavily.com/search',
					array(
						'timeout' => 15,
						'headers' => array( 'Content-Type' => 'application/json' ),
						'body'    => wp_json_encode(
							array(
								'api_key'     => $key,
								'query'       => 'test',
								'max_results' => 1,
							)
						),
					)
				);
				break;

			case 'serpapi':
				$res = wp_remote_get(
					'https://serpapi.com/account.json?api_key=' . rawurlencode( $key ),
					array( 'timeout' => 15 )
				);
				break;

			case 'google_places':
				$res = wp_remote_post(
					'https://places.googleapis.com/v1/places:searchText',
					array(
						'timeout' => 15,
						'headers' => array(
							'Content-Type'     => 'application/json',
							'X-Goog-Api-Key'   => $key,
							'X-Goog-FieldMask' => 'places.displayName',
						),
						'body'    => wp_json_encode(
							array(
								'textQuery'      => 'Kyiv',
								'maxResultCount' => 1,
							)
						),
					)
				);
				break;

			case 'google_cse_key':
				$cx = null !== $extra_val ? trim( $extra_val ) : self::get_key( 'google_cse_cx' );
				if ( '' === $cx ) {
					return array(
						'provider_id' => $provider_id,
						'status'      => 'invalid',
						'http_code'   => 0,
						'message'     => 'Заповніть також Search Engine ID (CX) для перевірки Google Custom Search.',
						'latency_ms'  => 0,
					);
				}
				$res = wp_remote_get(
					add_query_arg(
						array(
							'key' => $key,
							'cx'  => $cx,
							'q'   => 'test',
							'num' => 1,
						),
						'https://www.googleapis.com/customsearch/v1'
					),
					array( 'timeout' => 15 )
				);
				break;

			case 'pexels':
				$res = wp_remote_get(
					'https://api.pexels.com/v1/search?query=office&per_page=1',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => $key ),
					)
				);
				break;

			case 'unsplash':
				$res = wp_remote_get(
					'https://api.unsplash.com/search/photos?query=office&per_page=1',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Client-ID ' . $key ),
					)
				);
				break;

			case 'pixabay':
				$res = wp_remote_get(
					'https://pixabay.com/api/?key=' . rawurlencode( $key ) . '&q=office&per_page=3',
					array( 'timeout' => 15 )
				);
				break;

			case 'fal_ai':
				$res = wp_remote_get(
					'https://api.fal.ai/v1/models',
					array(
						'timeout' => 15,
						'headers' => array( 'Authorization' => 'Key ' . $key ),
					)
				);
				break;

			default:
				return array(
					'provider_id' => $provider_id,
					'status'      => 'error',
					'http_code'   => 0,
					'message'     => 'Невідомий провайдер: ' . $provider_id,
					'latency_ms'  => 0,
				);
		}

		$latency = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $res ) ) {
			return array(
				'provider_id' => $provider_id,
				'status'      => 'error',
				'http_code'   => 0,
				'message'     => 'Помилка мережі: ' . $res->get_error_message(),
				'latency_ms'  => $latency,
			);
		}

		$code     = (int) wp_remote_retrieve_response_code( $res );
		$raw_body = (string) wp_remote_retrieve_body( $res );
		$json     = json_decode( $raw_body, true );
		$err_msg  = '';

		if ( is_array( $json ) ) {
			if ( isset( $json['error']['message'] ) ) {
				$err_msg = (string) $json['error']['message'];
			} elseif ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
				$err_msg = $json['error'];
			} elseif ( isset( $json['message'] ) ) {
				$err_msg = (string) $json['message'];
			}
		}

		// DeepSeek returns 200 with is_available=false when balance is 0.
		if ( 'deepseek' === $provider_id && 200 === $code && is_array( $json ) && isset( $json['is_available'] ) && ! $json['is_available'] ) {
			return array(
				'provider_id' => $provider_id,
				'status'      => 'quota_exceeded',
				'http_code'   => 200,
				'message'     => 'Ключ валідний, але баланс DeepSeek вичерпано (0 кредитів).',
				'latency_ms'  => $latency,
			);
		}

		if ( $code >= 200 && $code < 300 ) {
			$extra_note = '';
			if ( 'serpapi' === $provider_id && isset( $json['total_searches_left'] ) ) {
				$extra_note = sprintf( ' (залишилось пошуків: %d)', (int) $json['total_searches_left'] );
			} elseif ( 'openrouter' === $provider_id && isset( $json['data']['limit_remaining'] ) && null !== $json['data']['limit_remaining'] ) {
				$extra_note = sprintf( ' (залишок ліміту: $%.2f)', (float) $json['data']['limit_remaining'] );
			}
			return array(
				'provider_id' => $provider_id,
				'status'      => 'valid',
				'http_code'   => $code,
				'message'     => 'Ключ працює коректно' . $extra_note,
				'latency_ms'  => $latency,
			);
		}

		$lower_err = strtolower( $err_msg . ' ' . $raw_body );
		if ( 402 === $code || 429 === $code || false !== strpos( $lower_err, 'quota' ) || false !== strpos( $lower_err, 'balance' ) || false !== strpos( $lower_err, 'credit' ) || false !== strpos( $lower_err, 'limit' ) ) {
			return array(
				'provider_id' => $provider_id,
				'status'      => 'quota_exceeded',
				'http_code'   => $code,
				'message'     => 'Закінчився баланс або вичерпано ліміт: ' . ( $err_msg ? $err_msg : 'HTTP ' . $code ),
				'latency_ms'  => $latency,
			);
		}

		if ( 401 === $code || 403 === $code || 400 === $code ) {
			return array(
				'provider_id' => $provider_id,
				'status'      => 'invalid',
				'http_code'   => $code,
				'message'     => 'Невірний або відхилений ключ: ' . ( $err_msg ? $err_msg : 'HTTP ' . $code ),
				'latency_ms'  => $latency,
			);
		}

		return array(
			'provider_id' => $provider_id,
			'status'      => 'error',
			'http_code'   => $code,
			'message'     => 'Помилка відповіді HTTP ' . $code . ( $err_msg ? ': ' . $err_msg : '' ),
			'latency_ms'  => $latency,
		);
	}

	/**
	 * Export all filled API keys and generation defaults as a clean portable bundle for transferring to another site.
	 */
	public static function export_api_bundle(): array {
		$settings    = snp_get_settings();
		$clean_keys  = array();
		foreach ( ( $settings['api_keys'] ?? array() ) as $k => $v ) {
			$trimmed = trim( (string) $v );
			if ( '' !== $trimmed ) {
				$clean_keys[ sanitize_key( (string) $k ) ] = $trimmed;
			}
		}

		return array(
			'format'                   => 'ai-mass-article-creator-apis',
			'version'                  => SNP_VERSION,
			'exported_at'              => gmdate( 'c' ),
			'editor_mode'              => $settings['editor_mode'] ?? 'auto',
			'default_post_status'      => $settings['default_post_status'] ?? 'draft',
			'uniqueness_min_threshold' => (int) ( $settings['uniqueness_min_threshold'] ?? 88 ),
			'image_min_relevance'      => (int) ( $settings['image_min_relevance'] ?? 75 ),
			'enable_osm_free'          => $settings['enable_osm_free'] ?? '1',
			'enable_wikipedia_free'    => $settings['enable_wikipedia_free'] ?? '1',
			'enable_wikimedia_free'    => $settings['enable_wikimedia_free'] ?? '1',
			'enable_openverse_free'    => $settings['enable_openverse_free'] ?? '1',
			'api_keys'                 => $clean_keys,
		);
	}

	/**
	 * Import an exported API bundle JSON string onto this WordPress site.
	 *
	 * @param string $json_raw Raw JSON bundle contents.
	 * @return int|WP_Error Count of imported keys on success.
	 */
	public static function import_api_bundle( string $json_raw ) {
		$decoded = json_decode( $json_raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['api_keys'] ) || ! is_array( $decoded['api_keys'] ) ) {
			return new WP_Error( 'snp_invalid_import', 'Невірний формат JSON-файлу експорту API.' );
		}

		$settings = snp_get_settings();
		$imported = 0;

		foreach ( $decoded['api_keys'] as $k => $v ) {
			$clean_key = sanitize_key( (string) $k );
			$clean_val = trim( sanitize_text_field( (string) $v ) );
			if ( '' !== $clean_key && '' !== $clean_val ) {
				$settings['api_keys'][ $clean_key ] = $clean_val;
				$imported++;
			}
		}

		if ( isset( $decoded['editor_mode'] ) && in_array( $decoded['editor_mode'], array( 'auto', 'elementor', 'gutenberg', 'classic' ), true ) ) {
			$settings['editor_mode'] = $decoded['editor_mode'];
		}
		if ( isset( $decoded['default_post_status'] ) && in_array( $decoded['default_post_status'], array( 'draft', 'publish', 'pending' ), true ) ) {
			$settings['default_post_status'] = $decoded['default_post_status'];
		}
		if ( isset( $decoded['uniqueness_min_threshold'] ) ) {
			$settings['uniqueness_min_threshold'] = max( 75, min( 98, (int) $decoded['uniqueness_min_threshold'] ) );
		}
		if ( isset( $decoded['image_min_relevance'] ) ) {
			$settings['image_min_relevance'] = max( 50, min( 95, (int) $decoded['image_min_relevance'] ) );
		}

		update_option( SNP_OPTION_KEY, $settings );
		return $imported;
	}
}
