<?php
/**
 * Serialized-safe DB migration: gratis-* -> juslintek-* (WordPress on SQLite).
 *
 * Usage:
 *   php migrate-gratis-to-juslintek.php --db=<.ht.sqlite> --target-url=<url> [--dry-run|--apply]
 *        [--src-root=<dir holding juslintek-* plugin dirs>] [--uploads=<uploads dir>]
 *        [--report=<file.json>] [--verify-only]
 *
 * --dry-run (default) runs the whole migration inside a transaction and rolls it back.
 * --apply takes a SQLite3::backup() copy (<db>.pre-migrate-<ts>.bak) first, then commits.
 * Re-running on a migrated DB changes nothing (idempotent).
 *
 * Names are validated against the juslintek-* plugin sources found under --src-root;
 * anything migrated that no plugin source mentions is listed under "unverified".
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

const OLD_HOST = 'gratis.superglobalsdevelopment.com';

$opt = getopt('', array('db:', 'target-url:', 'src-root:', 'uploads:', 'report:', 'dry-run', 'apply', 'verify-only', 'help'));
if (isset($opt['help']) || empty($opt['db'])) {
	fwrite(STDERR, "Usage: php migrate-gratis-to-juslintek.php --db=<path> --target-url=<url> [--dry-run|--apply] [--src-root=<dir>] [--uploads=<dir>] [--report=<file>] [--verify-only]\n");
	exit(isset($opt['help']) ? 0 : 2);
}
$apply   = isset($opt['apply']);
$db_path = $opt['db'];
$target  = rtrim((string) ($opt['target-url'] ?? ''), '/');
$root    = rtrim($opt['src-root'] ?? dirname(__DIR__, 2), '/');
if (!is_file($db_path)) {
	fwrite(STDERR, "DB not found: $db_path\n");
	exit(2);
}
if (!isset($opt['verify-only']) && !preg_match('#^https?://[^/\s]+$#', $target)) {
	fwrite(STDERR, "--target-url must look like http(s)://host[:port]\n");
	exit(2);
}

// ---- plugin slug map (old dir => new dir) ---------------------------------
$slug_map = array();
$rename_sh = dirname(__DIR__, 2) . '/bin/rename-workspace-dirs.sh';
if (is_file($rename_sh) && preg_match_all('/"(gratis-[a-z]+):(juslintek-[a-z-]+)"/', file_get_contents($rename_sh), $m, PREG_SET_ORDER)) {
	foreach ($m as $r) {
		$slug_map[ $r[1] ] = $r[2];
	}
}
if (!$slug_map) {
	$slug_map = array(
		'gratis-access' => 'juslintek-access-control', 'gratis-affiliate' => 'juslintek-affiliate', 'gratis-ai' => 'juslintek-ai-assistant',
		'gratis-analytics' => 'juslintek-analytics', 'gratis-automation' => 'juslintek-automation', 'gratis-backup' => 'juslintek-backup',
		'gratis-booking' => 'juslintek-booking', 'gratis-builder' => 'juslintek-block-builder', 'gratis-cache' => 'juslintek-cache',
		'gratis-cdn' => 'juslintek-cdn', 'gratis-commerce' => 'juslintek-commerce', 'gratis-community' => 'juslintek-community',
		'gratis-comply' => 'juslintek-consent-privacy', 'gratis-crm' => 'juslintek-crm', 'gratis-db' => 'juslintek-database-tools',
		'gratis-devtools' => 'juslintek-devtools', 'gratis-docs' => 'juslintek-docs', 'gratis-events' => 'juslintek-events',
		'gratis-fleet' => 'juslintek-fleet-manager', 'gratis-forms' => 'juslintek-forms', 'gratis-installer' => 'juslintek-suite-hub',
		'gratis-invoice' => 'juslintek-invoices', 'gratis-learn' => 'juslintek-lms', 'gratis-mail' => 'juslintek-smtp-mail',
		'gratis-media' => 'juslintek-media-folders', 'gratis-notify' => 'juslintek-push-notifications', 'gratis-popup' => 'juslintek-popups',
		'gratis-project' => 'juslintek-projects', 'gratis-reviews' => 'juslintek-reviews', 'gratis-security' => 'juslintek-security',
		'gratis-seo' => 'juslintek-seo-toolkit', 'gratis-social' => 'juslintek-social-share', 'gratis-tables' => 'juslintek-tables',
		'gratis-translate' => 'juslintek-translate', 'gratis-theme' => 'juslintek-theme',
	);
}
unset($slug_map['gratis-suite']);
uksort($slug_map, fn($a, $b) => strlen($b) <=> strlen($a));

// ---- fixed name maps ------------------------------------------------------
$cpt_map = array();
foreach (array('activity', 'contact', 'course', 'doc', 'event', 'form', 'invoice', 'lesson', 'popup', 'product', 'project', 'service', 'table', 'task', 'testimonial', 'appointment', 'order', 'listing', 'quiz', 'group', 'message', 'referral', 'affiliate') as $c) {
	$cpt_map[ 'gratis_' . $c ] = 'jltek_' . $c;
}
// Source taxonomy => target taxonomy. gratis_* first so they win on collisions.
$tax_map = array(
	'gratis_access_level' => 'juslintek_access_level', 'gratis_language' => 'juslintek_language', 'gratis_media_folder' => 'juslintek_media_folder',
	'doc_category' => 'juslintek_doc_category', 'contact_tag' => 'juslintek_contact_tag', 'task_status' => 'juslintek_task_status',
	'event_category' => 'juslintek_event_category', 'listing_category' => 'juslintek_listing_category', 'listing_location' => 'juslintek_listing_location',
	'media_folder' => 'juslintek_media_folder', 'access_level' => 'juslintek_access_level', 'language' => 'juslintek_language',
);
// Meta key renames scoped by (old) post type; '*' applies to any type.
$meta_map = array(
	'gratis_contact'     => array('_email' => '_juslintek_crm_email', '_name' => '_juslintek_crm_name', '_source' => '_juslintek_crm_source', '_form_id' => '_juslintek_crm_form_id'),
	'gratis_doc'         => array('_doc_order' => '_juslintek_doc_order'),
	'gratis_event'       => array('_capacity' => '_juslintek_events_capacity', '_end_date' => '_juslintek_events_end_date', '_start_date' => '_juslintek_events_start_date', '_venue' => '_juslintek_events_venue'),
	'gratis_form'        => array('_gratis_form_fields' => '_juslintek_form_fields', '_gratis_notification_email' => '_juslintek_form_notify'),
	'gratis_invoice'     => array('_client_email' => '_juslintek_invoice_client_email', '_client_name' => '_juslintek_invoice_client_name', '_due_date' => '_juslintek_invoice_due_date', '_items' => '_juslintek_invoice_items', '_status' => '_juslintek_invoice_status', '_total' => '_juslintek_invoice_total'),
	'gratis_lesson'      => array('_course_id' => '_juslintek_lms_course_id', '_order' => '_juslintek_lms_order'),
	'gratis_product'     => array('_price' => '_juslintek_commerce_price'),
	'gratis_service'     => array('_duration' => '_juslintek_booking_duration', '_price' => '_juslintek_booking_price'),
	'gratis_table'       => array('_table_data' => '_juslintek_tables_data'),
	'gratis_task'        => array('_priority' => '_juslintek_projects_priority', '_project_id' => '_juslintek_projects_project_id'),
	'gratis_testimonial' => array('_author_name' => '_juslintek_reviews_author_name', '_author_role' => '_juslintek_reviews_author_role', '_rating' => '_juslintek_reviews_rating'),
	'*'                  => array('_gratis_webp_done' => '_juslintek_cache_webp_done', '_gratis_seo_title' => '_juslintek_seo_title', '_gratis_seo_desc' => '_juslintek_seo_desc',
		'_gratis_seo_canonical' => '_juslintek_seo_canonical', '_gratis_seo_noindex' => '_juslintek_seo_noindex', '_gratis_seo_nofollow' => '_juslintek_seo_nofollow', '_gratis_seo_og_image' => '_juslintek_seo_og_image'),
);
// Options that do not follow the plain gratis_ -> juslintek_ prefix swap.
$opt_special = array(
	'gratis_automation_autoload_fixed' => 'juslintek_auto_autoload_fixed', 'gratis_project_seeded' => 'juslintek_projects_seeded',
	'gratis_redirects' => 'juslintek_cache_redirects', 'vlt_server_info' => 'juslintek_cache_server_info',
	'theme_mods_gratis-theme' => 'theme_mods_juslintek', 'theme_mods_gratis' => 'theme_mods_juslintek',
	'template' => null, 'stylesheet' => null,
);
foreach ($tax_map as $from => $to) {
	$opt_special[ $from . '_children' ] = $to . '_children';
}
$cron_special = array('vlt_cm_log_rotate' => 'juslintek_cache_log_rotate', 'vlt_trace_rotate' => 'juslintek_cache_trace_rotate');
$table_map    = array('wp_gratis_analytics_events' => 'wp_juslintek_analytics_events', 'wp_gratis_form_submissions' => 'wp_juslintek_form_submissions', 'wp_gratis_pageviews' => 'wp_juslintek_pageviews', 'wp_gratis_notify_subscribers' => 'wp_juslintek_notify_subscribers');
$upload_dirs  = array('gratis-docs' => 'juslintek-docs', 'gratis-security' => 'juslintek-security', 'vlt-cache-logs' => 'juslintek-cache-logs');

// ---- plugin source scan: registered names + file existence ----------------
$src_blob   = '';
$plugin_dirs = array();
foreach (glob($root . '/juslintek-*', GLOB_ONLYDIR) ?: array() as $d) {
	$plugin_dirs[ basename($d) ] = $d;
	$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS),
		fn($f) => !in_array($f->getFilename(), array('vendor', 'node_modules', 'tests', '.git'), true)));
	foreach ($it as $f) {
		if ($f->isFile() && 'php' === $f->getExtension()) {
			$src_blob .= file_get_contents($f->getPathname());
		}
	}
}
$shortcodes = array();
if (preg_match_all("/add_shortcode\(\s*'([a-z_-]+)'/", $src_blob, $m)) {
	$shortcodes = array_flip($m[1]);
}
$report = array('mode' => $apply ? 'apply' : 'dry-run', 'db' => $db_path, 'target' => $target, 'src_root' => $root, 'plugin_dirs' => count($plugin_dirs),
	'counts' => array(), 'renamed' => array(), 'dropped' => array(), 'skipped' => array(), 'unverified' => array(), 'unserialize_errors' => array());

$bump = function (string $k, int $n = 1) use (&$report) {
	$report['counts'][ $k ] = ($report['counts'][ $k ] ?? 0) + $n;
};

// ---- text rewriting -------------------------------------------------------
$host_q = preg_quote(OLD_HOST, '#');
$slug_alt = implode('|', array_map('preg_quote', array_keys($slug_map)));

$rewrite = function (string $s) use ($target, $host_q, $slug_map, $slug_alt, $shortcodes, $cpt_map): string {
	if ('' === $s || (false === stripos($s, 'gratis') && false === strpos($s, 'vlt-cache-logs'))) {
		return $s;
	}
	$o = $s;
	// (a) page/download URLs, plain and JSON-escaped slashes.
	$s = preg_replace_callback('#(?:https?:)?(\\\\?/\\\\?/)' . $host_q . '(\\\\?/)(features|downloads|demo|docs|reviews|about)(?=[\\\\/"\'?\#\s<>)\]]|$)#',
		fn($m) => str_replace('/', $m[2] === '/' ? '/' : '\\/', $target) . $m[2] . 'wordpress-plugins' . $m[2] . $m[3], $s);
	// download zips served from the old uploads folder
	$s = preg_replace_callback('#((?:https?:\\\\?/\\\\?/' . $host_q . ')?)(\\\\?/)wp-content\\\\?/uploads\\\\?/gratis-downloads\\\\?/(' . $slug_alt . ')-(\d[\w.]*)\.zip#',
		fn($m) => ('' === $m[1] ? '' : str_replace('/', $m[2] === '/' ? '/' : '\\/', $target)) . $m[2] . 'wordpress-plugins' . $m[2] . 'downloads' . $m[2] . $slug_map[ $m[3] ] . '-' . $m[4] . '.zip', $s);
	// (b) every other URL on the old host.
	$s = preg_replace_callback('#(?:https?:)?(\\\\?/\\\\?/)' . $host_q . '#', fn($m) => ('\\' === $m[1][0]) ? str_replace('/', '\\/', $target) : $target, $s);
	// relative docs links follow the docs rewrite slug
	$s = preg_replace('#(href=["\'])/docs/#', '$1/wordpress-plugins/docs/', $s);
	// theme paths + block theme references + block/pattern namespaces
	$s = preg_replace('#themes(\\\\?/)gratis(?:-theme)?(?=\\\\?/|["\'\s<)]|$)#', 'themes$1juslintek', $s);
	$s = preg_replace('#("theme"\s*:\s*")gratis(?:-theme)?"#', '$1juslintek"', $s);
	$s = preg_replace('#wp:gratis/#', 'wp:juslintek/', $s);
	$s = preg_replace('#(?<![\w/.-])gratis/(?=[a-z])#', 'juslintek/', $s);
	// protect everything under uploads and image file names from the blanket gratis- rewrite
	$keep = array();
	$s = preg_replace_callback('#[^\s"\'()<>=,]*(?:wp-content\\\\?/uploads\\\\?/|gratis[^\s"\'()<>=,]*\.(?:png|jpe?g|gif|webp|svg|ico|avif|mp4)\b)[^\s"\'()<>=,]*#i',
		function ($m) use (&$keep) {
			$keep[] = $m[0];
			return "\x01" . (count($keep) - 1) . "\x02";
		}, $s);
	// shortcodes, only for tags a juslintek plugin registers
	$s = preg_replace_callback('#\[(/?)gratis([-_])([a-z0-9_-]+)#', function ($m) use ($shortcodes) {
		$tag = 'juslintek' . $m[2] . $m[3];
		return isset($shortcodes[ $tag ]) ? '[' . $m[1] . $tag : $m[0];
	}, $s);
	// plugin slugs (text, paths, plugin files), then CPT/taxonomy names, then CSS classes
	$s = preg_replace_callback('#(?<![\w-])(' . $slug_alt . ')(?![\w])#', fn($m) => 'gratis-theme' === $m[1] ? 'juslintek' : $slug_map[ $m[1] ], $s);
	$s = preg_replace_callback('#(?<![\w])(gratis_[a-z]+)(?![\w])#', fn($m) => $cpt_map[ $m[1] ] ?? $m[1], $s);
	$s = preg_replace('#(?<![\w-])gratis-(?=[a-z])#', 'juslintek-', $s);
	$s = preg_replace_callback("#\x01(\d+)\x02#", function ($m) use (&$keep) {
		return $keep[ (int) $m[1] ];
	}, $s);
	return $s;
};

// ---- serialized-safe value transform --------------------------------------
$plugin_file = function (string $v) use ($slug_map, $root, $plugin_dirs, &$report): ?string {
	// returns new plugin file, '' to drop, null if not a plugin file entry
	if (!preg_match('#^([a-z0-9-]+)/([a-z0-9-]+\.php)$#', $v, $m)) {
		return null;
	}
	if (isset($slug_map[ $m[1] ]) && $m[2] === $m[1] . '.php') {
		$new = $slug_map[ $m[1] ];
		if ($plugin_dirs && !is_file("$root/$new/$new.php")) {
			$report['dropped'][] = "plugin $v (mapped $new/$new.php missing on disk)";
			return '';
		}
		return "$new/$new.php";
	}
	if ('cache-manager' === $m[1]) {
		$report['dropped'][] = "plugin $v (obsolete, replaced by juslintek-cache)";
		return '';
	}
	return null;
};

$walk = function ($v) use (&$walk, $rewrite, $plugin_file, $cpt_map) {
	if (is_string($v)) {
		$pf = $plugin_file($v);
		if (null !== $pf && '' !== $pf) {
			return $pf;
		}
		if (isset($cpt_map[ $v ])) {
			return $cpt_map[ $v ];
		}
		return transform_string($v, $rewrite, $walk);
	}
	if (is_array($v)) {
		$out = array();
		foreach ($v as $k => $x) {
			if (is_string($k) && null !== ($pk = $plugin_file($k)) && '' !== $pk) {
				$k = $pk;
			}
			$out[ $k ] = $walk($x);
		}
		return $out;
	}
	return $v;
};

function transform_string(string $v, callable $rewrite, callable $walk): string
{
	if (!preg_match('/^(?:[aOsCid]:|b:[01];|N;)/', $v) || false === strpos($v, ';') && false === strpos($v, '}')) {
		return $rewrite($v);
	}
	$un = @unserialize($v, array('allowed_classes' => false));
	if (false === $un && 'b:0;' !== $v) {
		return $rewrite($v); // plain text that merely looks serialized
	}
	if (serialize($un) !== $v) {
		return $v; // not byte-exact round-trippable (objects/references): leave untouched
	}
	$new = $walk($un);
	return serialize($new);
}

$is_serialized = fn(string $v) => (bool) preg_match('/^(?:[aOCsid]:\d|b:[01];|N;)/', $v) && (false !== @unserialize($v, array('allowed_classes' => false)) || 'b:0;' === $v);

// ---- open DB --------------------------------------------------------------
$db = new SQLite3($db_path);
$db->busyTimeout(10000);
$db->enableExceptions(true);
$list_tables = function () use ($db): array {
	$t = array();
	$r = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '\\_wp\\_sqlite%' ESCAPE '\\' AND name NOT LIKE '\\_mysql%' ESCAPE '\\'");
	while ($row = $r->fetchArray(SQLITE3_NUM)) {
		$t[] = $row[0];
	}
	return $t;
};
$tables = $list_tables();
$count_rows = function () use ($db, $list_tables): array {
	$c = array();
	$tables = $list_tables();
	foreach ($tables as $t) {
		$c[ $t ] = (int) $db->querySingle('SELECT COUNT(*) FROM "' . str_replace('"', '""', $t) . '"');
	}
	// tables renamed by migration are compared by their legacy name
	return $c;
};
$norm_counts = function (array $c) use ($table_map): array {
	$out = array();
	foreach ($c as $t => $n) {
		$out[ array_search($t, $table_map, true) ?: $t ] = $n;
	}
	ksort($out);
	return $out;
};

// ---- verification (read-only) --------------------------------------------
$verify = function () use ($db): array {
	$res = array('integrity_check' => $db->querySingle('PRAGMA integrity_check'), 'unserialize' => array(), 'unserialize_errors' => 0);
	foreach (array('wp_options' => array('option_id', 'option_value'), 'wp_postmeta' => array('meta_id', 'meta_value'), 'wp_usermeta' => array('umeta_id', 'meta_value'), 'wp_termmeta' => array('meta_id', 'meta_value'), 'wp_commentmeta' => array('meta_id', 'meta_value')) as $t => $cols) {
		$ok = $bad = $ser = 0;
		$q = $db->query("SELECT {$cols[0]}, {$cols[1]} FROM $t");
		while ($row = $q->fetchArray(SQLITE3_NUM)) {
			$val = (string) $row[1];
			if (!preg_match('/^(?:[aOCs]:\d+[:;]|[bid]:[\d.-]+;|N;)/', $val)) {
				continue;
			}
			$ser++;
			if (false === @unserialize($val) && 'b:0;' !== $val) {
				$bad++;
				$res['unserialize_errors']++;
				$res['bad_rows'][] = "$t#{$row[0]}";
			} elseif (!deep_ok(unserialize($val))) {
				$bad++;
			} else {
				$ok++;
			}
		}
		$res['unserialize'][ $t ] = array('serialized' => $ser, 'ok' => $ok, 'errors' => $bad);
	}
	return $res;
};
function deep_ok($v): bool
{
	if (is_array($v)) {
		foreach ($v as $x) {
			if (is_string($x) && preg_match('/^a:\d+:\{.*\}$/s', $x) && false === @unserialize($x)) {
				return false;
			}
			if (!deep_ok($x)) {
				return false;
			}
		}
	}
	return true;
}

if (isset($opt['verify-only'])) {
	echo json_encode($verify(), JSON_PRETTY_PRINT) . "\n";
	exit(0);
}

$before = $norm_counts($count_rows());
$report['counts_before'] = $before;
$report['verify_before'] = $verify();

if ($apply) {
	$bak = $db_path . '.pre-migrate-' . date('Ymd-His') . '.bak';
	$dst = new SQLite3($bak);
	if (!$db->backup($dst)) {
		fwrite(STDERR, "backup failed\n");
		exit(1);
	}
	$dst->close();
	$report['backup'] = $bak;
}

$db->exec('BEGIN IMMEDIATE');
try {
	// 1. wp_options -------------------------------------------------------
	$opts = array();
	$q = $db->query('SELECT option_id, option_name, option_value FROM wp_options ORDER BY option_id');
	while ($row = $q->fetchArray(SQLITE3_ASSOC)) {
		$opts[ $row['option_name'] ] = $row;
	}
	// gratis_-prefixed names go first so they win rename collisions with legacy unprefixed ones
	$q->finalize();
	uksort($opts, fn($a, $b) => (int) str_starts_with($b, 'gratis_') <=> (int) str_starts_with($a, 'gratis_'));
	$upd_opt = $db->prepare('UPDATE wp_options SET option_name = :n, option_value = :v WHERE option_id = :id');
	$del_opt = $db->prepare('DELETE FROM wp_options WHERE option_id = :id');
	$names   = array();
	foreach ($opts as $name => $row) {
		$id  = $row['option_id'];
		$val = (string) $row['option_value'];
		// transients regenerate on their own; legacy gratis ones are dead weight
		if (preg_match('/^_(?:site_)?transient(?:_timeout)?_(?:gratis|vlt)/', $name)) {
			$del_opt->bindValue(':id', $id);
			$del_opt->execute();
			$report['dropped'][] = "option $name (legacy transient)";
			$bump('options_dropped');
			unset($opts[ $name ]);
			continue;
		}
		if ('rewrite_rules' === $name) {
			$del_opt->bindValue(':id', $id);
			$del_opt->execute();
			$report['dropped'][] = 'option rewrite_rules (WordPress regenerates it; stale CPT slugs)';
			$bump('options_dropped');
			unset($opts[ $name ]);
			continue;
		}
		$newname = $name;
		if (array_key_exists($name, $opt_special) && null !== $opt_special[ $name ]) {
			$newname = $opt_special[ $name ];
		} elseif (str_starts_with($name, 'gratis_')) {
			$newname = 'juslintek_' . substr($name, 7);
		} elseif (str_starts_with($name, 'vlt_')) {
			$report['skipped'][] = "option $name (no juslintek equivalent known)";
		}
		if ($newname !== $name && isset($opts[ $newname ])) {
			$report['skipped'][] = "option $name (target $newname exists; left unrenamed)";
			$newname = $name;
		}
		$newval = $val;
		if (!str_starts_with($name, '_site_transient_') && !str_starts_with($name, '_transient_') && !in_array($name, array('wp_user_roles'), true)) {
			$newval = transform_string($val, $rewrite, $walk);
		}
		if (in_array($name, array('template', 'stylesheet'), true) && preg_match('/^(gratis|gratis-theme)$/', $val)) {
			$newval = 'juslintek';
		}
		if ('current_theme' === $name && preg_match('/^gratis/i', $val)) {
			$newval = 'Juslintek';
		}
		if ('active_plugins' === $name && $is_serialized($val)) {
			$arr = array();
			foreach ((array) unserialize($val) as $p) {
				$pf = is_string($p) ? $plugin_file($p) : null;
				if ('' !== $pf) {
					$arr[] = $pf ?? $p;
				}
			}
			$arr = array_values(array_unique($arr));
			sort($arr);
			$newval = serialize($arr);
		}
		if ('cron' === $name && $is_serialized($val)) {
			$cr = unserialize($newval);
			foreach ($cr as $ts => $hooks) {
				if (!is_array($hooks)) {
					continue;
				}
				$nh = array();
				foreach ($hooks as $hook => $ev) {
					$new = $cron_special[ $hook ] ?? (str_starts_with($hook, 'gratis_') ? 'juslintek_' . substr($hook, 7) : $hook);
					if ($new !== $hook) {
						$report['renamed']['cron'][ $hook ] = $new;
					}
					foreach ($ev as $sig => $e) {
						if (isset($e['schedule']) && 'gratis_five_minutes' === $e['schedule']) {
							$ev[ $sig ]['schedule'] = str_starts_with($new, 'juslintek_cache_') ? 'juslintek_cache_five_minutes' : 'juslintek_security_five_minutes';
							$report['renamed']['cron_schedule'][ $new ] = $ev[ $sig ]['schedule'];
						}
					}
					$nh[ $new ] = $ev;
				}
				$cr[ $ts ] = $nh;
			}
			$newval = serialize($cr);
		}
		if ('home' === $name || 'siteurl' === $name) {
			$newval = $target;
		}
		if ($newname !== $name || $newval !== $val) {
			if ($is_serialized($val) && false === @unserialize($newval) && 'b:0;' !== $newval) {
				throw new RuntimeException("serialization broke for option $name");
			}
			$upd_opt->bindValue(':n', $newname);
			$upd_opt->bindValue(':v', $newval);
			$upd_opt->bindValue(':id', $id);
			$upd_opt->execute();
			if ($newname !== $name) {
				$report['renamed']['options'][ $name ] = $newname;
				$names[] = $newname;
				unset($opts[ $name ]);
				$opts[ $newname ] = $row;
			}
			$bump('options_changed');
		}
	}
	$one_opt = fn($n) => $db->querySingle("SELECT COUNT(*) FROM wp_options WHERE option_name='" . SQLite3::escapeString($n) . "'");
	$slug_opt = 'juslintek_docs_rewrite_slug';
	if ($one_opt($slug_opt)) {
		$db->exec("UPDATE wp_options SET option_value='wordpress-plugins/docs' WHERE option_name='$slug_opt' AND option_value<>'wordpress-plugins/docs'");
	} else {
		$db->exec("INSERT INTO wp_options (option_name, option_value, autoload) VALUES ('$slug_opt','wordpress-plugins/docs','yes')");
		$bump('options_added');
	}

	// 2. taxonomies (before posts so collisions are decided on live data) ----
	$ren = $db->prepare('UPDATE wp_term_taxonomy SET taxonomy = :n WHERE taxonomy = :o');
	foreach ($tax_map as $old => $new) {
		$has = (int) $db->querySingle("SELECT COUNT(*) FROM wp_term_taxonomy WHERE taxonomy='" . SQLite3::escapeString($old) . "'");
		if (!$has) {
			continue;
		}
		$clash = (int) $db->querySingle("SELECT COUNT(*) FROM wp_term_taxonomy WHERE taxonomy='" . SQLite3::escapeString($new) . "'");
		if ($clash) {
			$report['skipped'][] = "taxonomy $old ($has terms): target $new already populated, left as-is";
			continue;
		}
		$ren->bindValue(':n', $new);
		$ren->bindValue(':o', $old);
		$ren->execute();
		$report['renamed']['taxonomy'][ $old ] = $new;
		$bump('taxonomy_rows', $has);
	}
	// wp_theme term gratis -> juslintek
	$db->exec("UPDATE wp_terms SET name='juslintek', slug='juslintek' WHERE term_id IN (SELECT term_id FROM wp_term_taxonomy WHERE taxonomy='wp_theme') AND slug IN ('gratis','gratis-theme')");

	// 3. post meta keys scoped by post type, then values ----------------------
	$ren_meta = $db->prepare('UPDATE wp_postmeta SET meta_key = :n WHERE meta_key = :o AND post_id IN (SELECT ID FROM wp_posts WHERE post_type = :t)');
	$ren_any  = $db->prepare('UPDATE wp_postmeta SET meta_key = :n WHERE meta_key = :o');
	foreach ($meta_map as $type => $pairs) {
		foreach ($pairs as $o => $n) {
			$stmt = '*' === $type ? $ren_any : $ren_meta;
			$stmt->bindValue(':n', $n);
			$stmt->bindValue(':o', $o);
			if ('*' !== $type) {
				$stmt->bindValue(':t', $type);
			}
			$stmt->execute();
			if ($db->changes()) {
				$report['renamed']['meta'][ $type . ':' . $o ] = $n . ' (' . $db->changes() . ')';
				$bump('meta_rows', $db->changes());
			}
		}
	}
	foreach (array(array('wp_postmeta', 'meta_id'), array('wp_usermeta', 'umeta_id'), array('wp_termmeta', 'meta_id'), array('wp_commentmeta', 'meta_id')) as $tm) {
		list($t, $pk) = $tm;
		$u = $db->prepare("UPDATE $t SET meta_value = :v WHERE $pk = :id");
		$q = $db->query("SELECT $pk, meta_key, meta_value FROM $t WHERE meta_value LIKE '%gratis%' OR meta_value LIKE '%vlt-cache-logs%'");
		$rows = array();
		while ($r = $q->fetchArray(SQLITE3_ASSOC)) {
			$rows[] = $r;
		}
		$q->finalize();
		foreach ($rows as $row) {
			if (in_array($row['meta_key'], array('_wp_attached_file', '_wp_attachment_metadata', 'wp_user_roles'), true)) {
				continue;
			}
			$val = (string) $row['meta_value'];
			$new = transform_string($val, $rewrite, $walk);
			if ($new !== $val) {
				if ($is_serialized($val) && false === @unserialize($new)) {
					throw new RuntimeException("serialization broke for $t#{$row[$pk]}");
				}
				$u->bindValue(':v', $new);
				$u->bindValue(':id', $row[$pk]);
				$u->execute();
				$bump($t . '_values');
			}
		}
	}

	// 4. posts: type + text columns --------------------------------------------
	$upt = $db->prepare('UPDATE wp_posts SET post_type = :n WHERE post_type = :o');
	foreach ($cpt_map as $o => $n) {
		$upt->bindValue(':n', $n);
		$upt->bindValue(':o', $o);
		$upt->execute();
		if ($db->changes()) {
			$report['renamed']['post_type'][ $o ] = $n . ' (' . $db->changes() . ')';
			$bump('posts_retyped', $db->changes());
		}
	}
	$up = $db->prepare('UPDATE wp_posts SET post_content = :c, post_excerpt = :e, post_content_filtered = :f, guid = :g WHERE ID = :id');
	$q  = $db->query("SELECT ID, post_content, post_excerpt, post_content_filtered, guid FROM wp_posts WHERE post_content LIKE '%gratis%' OR post_excerpt LIKE '%gratis%' OR post_content_filtered LIKE '%gratis%' OR guid LIKE '%gratis%'");
	$prow = array();
	while ($r = $q->fetchArray(SQLITE3_ASSOC)) {
		$prow[] = $r;
	}
	$q->finalize();
	foreach ($prow as $row) {
		$new = array_map($rewrite, array($row['post_content'], $row['post_excerpt'], $row['post_content_filtered'], $row['guid']));
		if ($new !== array_values(array_slice($row, 1))) {
			$up->bindValue(':c', $new[0]);
			$up->bindValue(':e', $new[1]);
			$up->bindValue(':f', $new[2]);
			$up->bindValue(':g', $new[3]);
			$up->bindValue(':id', $row['ID']);
			$up->execute();
			$bump('posts_text');
		}
	}
	if ($db->querySingle("SELECT COUNT(*) FROM wp_posts WHERE post_content LIKE '%gratis.superglobalsdevelopment.com%'")) {
		$report['skipped'][] = 'posts still containing old host after rewrite';
	}

	// doc slugs follow the plugin slug map so the rewritten /docs/<slug>/ links resolve
	$dn = $db->prepare("UPDATE wp_posts SET post_name = :n WHERE post_type = 'jltek_doc' AND post_name = :o");
	foreach ($slug_map as $o => $n) {
		$n = 'gratis-theme' === $o ? 'juslintek' : $n;
		if ((int) $db->querySingle("SELECT COUNT(*) FROM wp_posts WHERE post_type='jltek_doc' AND post_name='" . SQLite3::escapeString($n) . "'")) {
			continue;
		}
		$dn->bindValue(':n', $n);
		$dn->bindValue(':o', $o);
		$dn->execute();
		if ($db->changes()) {
			$report['renamed']['doc_slugs'][ $o ] = $n;
			$bump('doc_slugs');
		}
	}

	// 5. custom tables (+ indexes + WP-SQLite information_schema bookkeeping) ----
	foreach ($table_map as $o => $n) {
		if (!in_array($o, $tables, true)) {
			continue;
		}
		if (in_array($n, $tables, true)) {
			$report['skipped'][] = "table $o (target $n exists)";
			continue;
		}
		$idx = array();
		$q   = $db->query("SELECT name, sql FROM sqlite_master WHERE type='index' AND tbl_name='$o' AND sql IS NOT NULL");
		while ($row = $q->fetchArray(SQLITE3_ASSOC)) {
			$idx[] = $row;
		}
		$q->finalize();
		foreach ($idx as $row) {
			$db->exec('DROP INDEX "' . $row['name'] . '"');
		}
		$db->exec("ALTER TABLE \"$o\" RENAME TO \"$n\"");
		foreach ($idx as $row) {
			$db->exec(str_replace($o, $n, preg_replace('/\bON\s+"?' . preg_quote($o, '/') . '"?/i', 'ON "' . $n . '"', $row['sql'])));
		}
		$is = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE '\\_wp\\_sqlite\\_mysql\\_information\\_schema%' ESCAPE '\\'");
		$is_tables = array();
		while ($t = $is->fetchArray(SQLITE3_NUM)) {
			$is_tables[] = $t;
		}
		$is->finalize();
		foreach ($is_tables as $t) {
			$ci   = $db->query('PRAGMA table_info("' . $t[0] . '")');
			$cols = array();
			while ($c = $ci->fetchArray(SQLITE3_ASSOC)) {
				$cols[] = $c;
			}
			$ci->finalize();
			foreach ($cols as $c) {
				if (in_array(strtoupper($c['name']), array('TABLE_NAME', 'INDEX_NAME', 'CONSTRAINT_NAME', 'REFERENCED_TABLE_NAME'), true)) {
					$db->exec('UPDATE "' . $t[0] . '" SET "' . $c['name'] . "\" = REPLACE(\"{$c['name']}\", '$o', '$n') WHERE \"{$c['name']}\" LIKE '" . str_replace('_', '\\_', $o) . "%' ESCAPE '\\'");
				}
			}
		}
		$db->exec("UPDATE _mysql_data_types_cache SET \"table\" = '$n' WHERE \"table\" = '$o'");
		$report['renamed']['tables'][ $o ] = $n;
	}

	// 6. unverified names ---------------------------------------------------
	$check = array_merge(
		array_values($report['renamed']['options'] ?? array()),
		array_values($report['renamed']['taxonomy'] ?? array()),
		array_values($report['renamed']['cron'] ?? array()),
		array_values($report['renamed']['tables'] ?? array()),
		array_map(fn($v) => preg_replace('/ \(\d+\)$/', '', $v), array_values($report['renamed']['meta'] ?? array())),
		array_map(fn($v) => preg_replace('/ \(\d+\)$/', '', $v), array_values($report['renamed']['post_type'] ?? array()))
	);
	foreach (array_unique($check) as $n) {
		$bare = preg_replace('/^wp_/', '', $n);
		if ($src_blob && false === strpos($src_blob, $bare)) {
			$report['unverified'][] = $n;
		}
	}
	$after = $norm_counts($count_rows());
	$delta = array();
	foreach ($before as $k => $n) {
		if ($n !== ($after[ $k ] ?? 0)) {
			$delta[ $k ] = ($after[ $k ] ?? 0) - $n;
		}
	}
	// wp_options legitimately shrinks (dropped legacy transients) and gains the docs slug
	$report['options_row_delta'] = $delta['wp_options'] ?? 0;
	unset($delta['wp_options']);
	$report['row_delta'] = $delta;
	$resid = array();
	foreach (array('wp_options' => 'option_name || option_value', 'wp_postmeta' => 'meta_key || meta_value', 'wp_posts' => "post_type || post_content || guid", 'wp_usermeta' => 'meta_value', 'wp_term_taxonomy' => 'taxonomy') as $t => $expr) {
		$resid[ $t ] = (int) $db->querySingle("SELECT COUNT(*) FROM $t WHERE ($expr) LIKE '%gratis%'");
	}
	$report['residual_gratis_rows'] = $resid;
	$report['verify_after'] = $verify();
	$fail = 'ok' !== $report['verify_after']['integrity_check'] || $report['verify_after']['unserialize_errors'] || $delta;
	if ($fail && $apply) {
		throw new RuntimeException('post-migration checks failed (integrity/unserialize/row delta)');
	}
	$db->exec($apply ? 'COMMIT' : 'ROLLBACK');
} catch (Throwable $e) {
	$db->exec('ROLLBACK');
	fwrite(STDERR, 'ABORTED, rolled back: ' . $e->getMessage() . "\n");
	exit(1);
}

// ---- uploads dirs ----------------------------------------------------------
if ($apply && !empty($opt['uploads']) && is_dir($opt['uploads'])) {
	foreach ($upload_dirs as $o => $n) {
		$from = rtrim($opt['uploads'], '/') . "/$o";
		$to   = rtrim($opt['uploads'], '/') . "/$n";
		if (is_dir($from) && !file_exists($to) && rename($from, $to)) {
			$report['renamed']['upload_dirs'][ $o ] = $n;
		}
	}
}

$report['counts_after'] = $after;
if (!empty($opt['report'])) {
	file_put_contents($opt['report'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}
$brief = $report;
unset($brief['counts_before'], $brief['counts_after']);
echo json_encode($brief, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit(('ok' === $report['verify_after']['integrity_check'] && 0 === $report['verify_after']['unserialize_errors'] && !$report['row_delta']) ? 0 : 1);
