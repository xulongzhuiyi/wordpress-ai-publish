<?php

/**
 * ============================================================
 * 模块：数据库条目管理 (Database Entries)
 * 文件：includes/db-entries.php
 * ============================================================
 *
 * 作用：
 *   - 封装对自定义表 {prefix}ai_publish_entries 的全部 CRUD 操作
 *   - 提供插件激活时的建表 SQL
 *   - 隔离所有 $wpdb 调用，上层模块无需直接操作数据库
 *
 * 数据表结构：
 *   id             mediumint(9) AUTO_INCREMENT PRIMARY KEY
 *   title          text NOT NULL
 *   summary        text
 *   category_id    int DEFAULT 0
 *   category_name  varchar(255) DEFAULT ''
 *   tags           text
 *   created_at     datetime DEFAULT CURRENT_TIMESTAMP
 *   published      tinyint(1) DEFAULT 0
 *   published_time datetime DEFAULT NULL
 *   post_url       text
 *
 * 输入/输出：
 *   wp_ai_db_get_table_name()        → string（表全名）
 *   wp_ai_db_create_table()          → void（建表，幂等）
 *   wp_ai_db_get_all_entries()       → array[]（所有行数组）
 *   wp_ai_db_get_all_titles()        → string[]（所有已有标题）
 *   wp_ai_db_save_entry(array)       → int（新建时返回 insert_id，更新时返回 id）
 *   wp_ai_db_delete_entry(int)       → bool
 *   wp_ai_db_insert_generated(array) → int（insert_id）
 *   wp_ai_db_mark_published(int, array) → void
 *   wp_ai_db_update_tags(int, string) → void
 *
 * 如何调用：
 *   require_once plugin_dir_path(__FILE__) . 'includes/db-entries.php';
 *   $entries = wp_ai_db_get_all_entries();
 *
 * 依赖模块：
 *   - includes/task-status.php（wp_ai_publish_log）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

// ---------------------------------------------------------------------------
// 表名辅助
// ---------------------------------------------------------------------------

/**
 * 返回带 WordPress 表前缀的完整表名。
 *
 * @return string
 */
function wp_ai_db_get_table_name(): string
{
  global $wpdb;
  return $wpdb->prefix . 'ai_publish_entries';
}

// ---------------------------------------------------------------------------
// 建表（激活钩子使用）
// ---------------------------------------------------------------------------

/**
 * 创建自定义表（幂等，通过 dbDelta 实现）。
 *
 * @return void
 */
function wp_ai_db_create_table(): void
{
  global $wpdb;
  $table   = wp_ai_db_get_table_name();
  $charset = $wpdb->get_charset_collate();

  $sql = "CREATE TABLE {$table} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        title text NOT NULL,
        summary text,
        category_id int DEFAULT 0,
        category_name varchar(255) DEFAULT '',
        tags text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        article_generated_at datetime DEFAULT NULL,
        published tinyint(1) DEFAULT 0,
        published_time datetime DEFAULT NULL,
        post_url text,
        task_id varchar(50) DEFAULT 'default',
        PRIMARY KEY  (id),
        KEY idx_task_published_created (task_id, published, created_at),
        KEY idx_task_created (task_id, created_at),
        KEY idx_task_published_time (task_id, published_time)
    ) {$charset};";

  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta($sql);

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][db-entries] 建表完成: ' . $table);
  }
}

// ---------------------------------------------------------------------------
// 查询
// ---------------------------------------------------------------------------

/**
 * 获取表中所有条目（关联数组）。
 *
 * @return array<int, array<string, mixed>>
 */
function wp_ai_db_get_all_entries(): array
{
  global $wpdb;
  $table  = wp_ai_db_get_table_name();
  $rows   = $wpdb->get_results("SELECT * FROM {$table}", ARRAY_A);
  $result = is_array($rows) ? $rows : [];

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][db-entries] get_all_entries 返回 ' . count($result) . ' 行');
  }

  return $result;
}

/**
 * 分页获取表中条目（支持过滤和排序）。
 *
 * @param int $page 页码（从 1 开始）
 * @param int $per_page 每页数量
 * @param array $args 可选参数：category_name, status, orderby, order
 * @return array<int, array<string, mixed>>
 */
function wp_ai_db_get_entries_paginated(int $page = 1, int $per_page = 20, array $args = []): array
{
  global $wpdb;
  $table  = wp_ai_db_get_table_name();
  $offset = max(0, ($page - 1) * $per_page);
  $limit  = max(1, $per_page);

  $where = ['1=1'];
  $prepare_args = [];

  if (isset($args['task_id']) && $args['task_id'] !== '') {
    $where[] = "task_id = %s";
    $prepare_args[] = $args['task_id'];
  }

  if (isset($args['category_name']) && $args['category_name'] !== '') {
    $where[] = "category_name = %s";
    $prepare_args[] = $args['category_name'];
  }

  if (isset($args['status']) && $args['status'] !== '') {
    $where[] = "published = %d";
    $prepare_args[] = intval($args['status']);
  }

  $where_sql = implode(' AND ', $where);

  $allowed_orderby = ['created_at', 'article_generated_at', 'published_time'];
  $orderby = in_array($args['orderby'] ?? '', $allowed_orderby) ? $args['orderby'] : 'created_at';
  $order = strtoupper($args['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

  $prepare_args[] = $limit;
  $prepare_args[] = $offset;

  $sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
  $sql_prepared = $wpdb->prepare($sql, ...$prepare_args);

  $rows   = $wpdb->get_results($sql_prepared, ARRAY_A);
  $result = is_array($rows) ? $rows : [];

  if (WP_AI_DEBUG) {
    wp_ai_publish_log(sprintf('[DEBUG][db-entries] get_entries_paginated 返回 %d 行', count($result)));
  }

  return $result;
}

/**
 * 获取表中条目总数（支持过滤）。
 *
 * @param array $args 可选参数：category_name, status
 * @return int
 */
function wp_ai_db_get_entries_count(array $args = []): int
{
  global $wpdb;
  $table = wp_ai_db_get_table_name();

  $where = ['1=1'];
  $prepare_args = [];

  if (isset($args['task_id']) && $args['task_id'] !== '') {
    $where[] = "task_id = %s";
    $prepare_args[] = $args['task_id'];
  }

  if (isset($args['category_name']) && $args['category_name'] !== '') {
    $where[] = "category_name = %s";
    $prepare_args[] = $args['category_name'];
  }

  if (isset($args['status']) && $args['status'] !== '') {
    $where[] = "published = %d";
    $prepare_args[] = intval($args['status']);
  }

  $where_sql = implode(' AND ', $where);
  $sql = "SELECT COUNT(id) FROM {$table} WHERE {$where_sql}";

  if (!empty($prepare_args)) {
    $sql = $wpdb->prepare($sql, ...$prepare_args);
  }

  return (int) $wpdb->get_var($sql);
}

/**
 * 获取特定任务下所有已有标题（用于去重）。
 *
 * @param string $task_id 任务 ID
 * @return string[]
 */
function wp_ai_db_get_all_titles(string $task_id = 'default'): array
{
  global $wpdb;
  $table  = wp_ai_db_get_table_name();
  $titles = $wpdb->get_col($wpdb->prepare("SELECT title FROM {$table} WHERE task_id = %s", $task_id));
  return is_array($titles) ? $titles : [];
}

// ---------------------------------------------------------------------------
// 增 / 改
// ---------------------------------------------------------------------------

/**
 * 保存（新建或更新）一个条目。
 *
 * 传入 $data['id'] > 0 时执行 UPDATE，否则执行 INSERT。
 *
 * @param  array<string, mixed> $data 字段值（id, title, summary, category_name, category_id, tags）
 * @return int 条目 ID（新建时为 insert_id，更新时为传入的 id）
 */
function wp_ai_db_save_entry(array $data): int
{
  global $wpdb;
  $table = wp_ai_db_get_table_name();
  $id    = intval($data['id'] ?? 0);

  $fields = [
    'title'         => sanitize_text_field($data['title'] ?? ''),
    'summary'       => sanitize_textarea_field($data['summary'] ?? ''),
    'category_name' => sanitize_text_field($data['category_name'] ?? ''),
    'category_id'   => intval($data['category_id'] ?? 0),
    'task_id'       => sanitize_text_field($data['task_id'] ?? 'default'),
  ];
  if (isset($data['tags'])) {
    $fields['tags'] = sanitize_text_field($data['tags']);
  }

  if ($id > 0) {
    if ($wpdb->update($table, $fields, ['id' => $id]) === false) {
      wp_ai_publish_log("[ERROR][db-entries] update 失败 id={$id}: " . $wpdb->last_error);
      return 0; // 返回 0 表示失败
    }
    if (WP_AI_DEBUG) {
      wp_ai_publish_log("[DEBUG][db-entries] update 条目 id={$id}");
    }
    return $id;
  }

  if ($wpdb->insert($table, $fields) === false) {
    wp_ai_publish_log("[ERROR][db-entries] insert 失败: " . $wpdb->last_error);
    return 0;
  }

  $new_id = (int) $wpdb->insert_id;

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] insert 新条目 id={$new_id} title={$fields['title']}");
  }

  return $new_id;
}

/**
 * 插入一条 AI 生成的标题/摘要条目（generate 流程专用）。
 *
 * @param  array<string, mixed> $data 必须包含 title, summary, category_name, category_id, tags
 * @return int insert_id
 */
function wp_ai_db_insert_generated(array $data): int
{
  global $wpdb;
  $table = wp_ai_db_get_table_name();

  $insert_res = $wpdb->insert($table, [
    'title'         => $data['title']         ?? '',
    'summary'       => $data['summary']        ?? '',
    'tags'          => $data['tags']           ?? '',
    'category_name' => $data['category_name']  ?? '',
    'category_id'   => intval($data['category_id'] ?? 0),
    'created_at'    => current_time('mysql'),
    'published'     => 0,
    'task_id'       => $data['task_id'] ?? 'default',
  ]);

  if ($insert_res === false) {
    wp_ai_publish_log("[ERROR][db-entries] insert_generated 失败: " . $wpdb->last_error);
    return 0;
  }

  $id = (int) $wpdb->insert_id;

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] insert_generated id={$id} title={$data['title']}");
  }

  return $id;
}

/**
 * 将条目标记为已发布，并写入时间和 URL。
 *
 * @param  int                  $id          条目 ID
 * @param  array<string, mixed> $publish_data 必须包含 published_time(string) 和 post_url(string)
 * @return void
 */
function wp_ai_db_mark_published(int $id, array $publish_data): void
{
  global $wpdb;
  $table = wp_ai_db_get_table_name();

  $wpdb->update(
    $table,
    [
      'published'            => 1,
      'published_time'       => $publish_data['published_time']       ?? current_time('mysql'),
      'article_generated_at' => $publish_data['article_generated_at'] ?? current_time('mysql'),
      'post_url'             => $publish_data['post_url']             ?? '',
    ],
    ['id' => $id]
  );

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] mark_published id={$id} url={$publish_data['post_url']}");
  }
}

/**
 * 更新条目的 tags 字段（JSON 字符串）。
 *
 * @param  int    $id        条目 ID
 * @param  string $tags_json JSON 编码的 tags 数组
 * @return void
 */
function wp_ai_db_update_tags(int $id, string $tags_json): void
{
  global $wpdb;
  $table = wp_ai_db_get_table_name();
  $wpdb->update($table, ['tags' => $tags_json], ['id' => $id]);

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] update_tags id={$id}");
  }
}

// ---------------------------------------------------------------------------
// 删除
// ---------------------------------------------------------------------------

/**
 * 删除指定 ID 的条目。
 *
 * @param  int  $id 条目 ID
 * @return bool 成功返回 true，ID 无效时返回 false
 */
function wp_ai_db_delete_entry(int $id): bool
{
  if ($id <= 0) {
    return false;
  }

  global $wpdb;
  $table  = wp_ai_db_get_table_name();
  $result = $wpdb->delete($table, ['id' => $id]);

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] delete id={$id} result=" . var_export($result, true));
  }

  return $result !== false;
}

/**
 * 批量删除指定 ID 的条目。
 *
 * @param  int[] $ids 条目 ID 数组
 * @return int 成功删除的行数
 */
function wp_ai_db_bulk_delete_entries(array $ids): int
{
  if (empty($ids)) {
    return 0;
  }

  global $wpdb;
  $table = wp_ai_db_get_table_name();

  $clean_ids = array_filter(array_map('intval', $ids));
  if (empty($clean_ids)) {
    return 0;
  }

  $in_clause = implode(',', $clean_ids);
  $result = $wpdb->query("DELETE FROM {$table} WHERE id IN ({$in_clause})");

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][db-entries] bulk_delete count=" . count($clean_ids) . " result=" . var_export($result, true));
  }

  return $result !== false ? (int)$result : 0;
}
