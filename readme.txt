=== Ai mass article creator ===
Contributors: portallcomua
Tags: ai writer, content rewriter, gallery, elementor, ua project manager
Requires at least: 6.0
Tested up to: 6.8
Requires PHP:      8.0
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Генератор унікальних статей із глибоким рерайтом, точним підбором фото та галерей під тему чи підприємство та оплатою Pro через UA Project Manager.

== Description ==

Ai mass article creator автоматизує створення редакційних матеріалів у WordPress із двома режимами роботи, суворим контролем унікальності тексту та 100% тематичною перевіркою зображень:

* Режим 1 (За темою і тегами): вкажіть тему (наприклад, «Історії успіху») та теги через кому (`it, технології`).
* Режим 2 (Пошук по підприємству): вкажіть назву компанії (наприклад, «Фабрика Грона») та адресу/місто/країну (`Україна`, `Сквира, Київська область`).
* Глибокий багатоетапний рерайт із математичною перевіркою N-gram унікальності.
* 100% релевантний підбір фото: автоматичне встановлення головного зображення (Featured Image) та створення стандартної редагованої галереї WordPress під статтею.
* Автоматична адаптація під мову сайту: українська (`uk`) або англійська (`en`) для будь-якої іншої мови.
* Автоматичне визначення редактора: Elementor, Gutenberg (Block Editor) або Classic Editor.
* Безкоштовний період: 10 днів повного доступу до всього функціоналу без обмежень.
* Прозорі тарифи Free (10 днів) / Pro через Freemius (без SDK) та UA Project Manager PayBox із автоматичною конвертацією ціни в гривню за курсом НБУ на українських сайтах.
* Генерація редакційних коментарів до статей із публікацією одразу.
* Жива перевірка всіх API-ключів (валідний / невірний / закінчився баланс) та експорт/імпорт усіх API у JSON для переносу на інший сайт.
* Підтримка всіх популярних платних і безкоштовних API (працюють виключно при заповненому полі ключа).

== Changelog ==

= 2.1.0 =
* Added automatic topic expansion: a broad topic can first be converted into a list of distinct, real people or companies; manually supplied multi-line lists remain unchanged.
* Improved editorial prompts to require the exact named subject in the headline and introduction, specific narrative angles, entity-level details, and factual restraint instead of generic success-story filler.
* Added Rank Math-compatible SEO title, meta description and focus keyword metadata.
* Added Article Schema.org JSON-LD when Rank Math/Yoast is not already providing structured data.
* Added contextual internal links to relevant published articles where the title naturally appears in the generated text.
* Added an editorial SEO quality checklist and an on-site 4-gram similarity estimate, shown with the source-text uniqueness estimate.
* Kept UAPM PayBox service ID 14, project key, PRO whitelist flow, and GitHub Releases updater; refreshed updater cache key.


= 2.0.8 =
* Fixed fatal errors caused by missing Pro-status methods used during activation, article generation, and dashboard rendering.
* Treats non-expiring PayBox whitelist access as active and correctly rejects expired Pro licenses.
* Avoids manually reactivating the plugin from the upgrader post-install hook; WordPress core restores active plugins after updates.
* Refreshes the updater metadata cache key for the new release.

= 2.0.7 =
* Fixed immediate PayBox domain-whitelist activation: refresh license status when the plugin dashboard opens and added a manual PRO/whitelist verification button.
* Resolve PayBox status by the canonical project slug and recognize active/unlimited license states.
* Preserve a previously confirmed PRO activation during temporary PayBox/network failures.
* Improved GitHub release metadata cache refresh.

= 2.0.6 =
* Improved PayBox domain-status request compatibility and release packaging.


= 2.0.5 =
* Added varied Ukrainian display names and surnames for generated comment authors.
* Kept generated comments as standalone comments with no WordPress user account, email, or profile link.

= 2.0.4 =
* Added title search and alphabetical sorting to the existing-article comments list.
* Improved GitHub update compatibility by avoiding a saved token for public release metadata.
* Added the site domain alongside the site URL in Pay Box requests.


= 2.0.4 =
* Коментарі створюються від імені «Редакція» без прив’язки до облікового запису адміністратора та одразу публікуються.
* У PRO приховано вкладку тарифів; додано зелений статус «PRO активовано — без обмежень».


= 2.0.2 =
* Existing article comments: select one, several, or all published posts.
* New article generation: optionally create comments automatically using the chosen count and style.
* Tightened image subject matching to reject unrelated photos even from trusted image sources.



= 2.0.1 =
* Повернуто окрему вкладку «Коментарі» для AI-генерації коментарів до опублікованих статей.
* Коментарі створюються як чернетки на модерації з прозорою позначкою про генерацію ШІ.

= 2.0.0 =
* Додано 10-денний безкоштовний повний доступ до всіх функцій плагіна та інтеграцію Freemius (по посиланню без SDK) із фіксацією платежів у UA Project Manager PayBox.
* Додано автоматичну конвертацію вартості Pro з Freemius у гривню за офіційним курсом НБУ для української версії.
* Додано перевірку працездатності API-ключів та експорт/імпорт усіх API для переносу на інші сайти.
* Реалізовано двоступеневий глибокий рерайт із перевіркою 4-gram унікальності та 100% тематичний підбір фото.
