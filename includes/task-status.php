<?php

/**
 * 任务状态与运行日志。
 *
 * 说明：
 * - 统一写入插件运行日志。
 * - 按任务类型和 task_id 保存生成/发布状态。
 * - 默认兼容旧版全局状态 key，避免升级后立即丢失状态。
 */

if (!defined('ABSPATH')) {
  exit;
}

/**
 * 写入一条运行日志到 wp_options。
 *
 * DEBUG 关闭时，仅保留带 [ERROR] 前缀的日志。
 *
 * @param string $msg 日志内容
 * @return void
 */
function wp_ai_publish_log(string $msg): void
{
  if (!WP_AI_DEBUG && strpos($msg, '[ERROR]') === false) {
    return;
  }

  $logs = get_option('wp_ai_publish_log', []);
  $logs[] = current_time('mysql') . ' ' . $msg;

  if (count($logs) > 1000) {
    $logs = array_slice($logs, -1000);
  }

  update_option('wp_ai_publish_log', $logs, false);
}

/**
 * 规范化 task_id，避免 option key 混入非法字符。
 *
 * @param string $task_id 任务 ID
 * @return string
 */
function wp_ai_normalize_task_id(string $task_id): string
{
  $normalized = sanitize_key($task_id);
  return $normalized !== '' ? $normalized : 'default';
}

/**
 * 返回任务状态的新 option key。
 *
 * @param string $task    状态类型 generate / publish
 * @param string $task_id 任务 ID
 * @return string
 */
function wp_ai_get_task_status_option_key(string $task, string $task_id = 'default'): string
{
  return sprintf(
    'wp_ai_%s_status_%s',
    sanitize_key($task),
    wp_ai_normalize_task_id($task_id)
  );
}

/**
 * 返回旧版全局状态 option key。
 *
 * @param string $task 状态类型
 * @return string
 */
function wp_ai_get_legacy_task_status_option_key(string $task): string
{
  return sprintf('wp_ai_%s_status', sanitize_key($task));
}

/**
 * 读取任务状态。
 *
 * @param string $task    状态类型 generate / publish
 * @param string $task_id 任务 ID
 * @return array{task: string, task_id: string, running: bool, stopped: bool, total: int, done: int, message: string, updated_at: string}
 */
function wp_ai_get_task_status(string $task, string $task_id = 'default'): array
{
  $task_id = wp_ai_normalize_task_id($task_id);
  $defaults = [
    'task' => $task,
    'task_id' => $task_id,
    'running' => false,
    'stopped' => false,
    'total' => 0,
    'done' => 0,
    'message' => '',
    'updated_at' => current_time('mysql'),
  ];

  $status = get_option(wp_ai_get_task_status_option_key($task, $task_id), null);

  if (!is_array($status) && $task_id === 'default') {
    $status = get_option(wp_ai_get_legacy_task_status_option_key($task), []);
  }

  if (!is_array($status)) {
    return $defaults;
  }

  $result = wp_parse_args($status, $defaults);
  $result['task'] = $task;
  $result['task_id'] = $task_id;

  if (WP_AI_DEBUG) {
    wp_ai_publish_log(
      "[DEBUG][task-status] get_task_status({$task}, {$task_id}): "
        . "running={$result['running']} done={$result['done']}/{$result['total']}"
    );
  }

  return $result;
}

/**
 * 更新任务状态。
 *
 * @param string               $task    状态类型 generate / publish
 * @param array<string, mixed> $status  要更新的字段
 * @param string               $task_id 任务 ID
 * @return void
 */
function wp_ai_set_task_status(string $task, array $status, string $task_id = 'default'): void
{
  $task_id = wp_ai_normalize_task_id($task_id);
  $current = wp_ai_get_task_status($task, $task_id);
  $merged = wp_parse_args($status, $current);
  $merged['task'] = $task;
  $merged['task_id'] = $task_id;
  $merged['updated_at'] = current_time('mysql');

  update_option(wp_ai_get_task_status_option_key($task, $task_id), $merged, false);

  if ($task_id === 'default') {
    update_option(wp_ai_get_legacy_task_status_option_key($task), $merged, false);
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log(
      "[DEBUG][task-status] set_task_status({$task}, {$task_id}): "
        . "running={$merged['running']} done={$merged['done']}/{$merged['total']} "
        . "msg={$merged['message']}"
    );
  }
}

/**
 * 删除某个 task_id 的运行状态。
 *
 * @param string $task    状态类型 generate / publish
 * @param string $task_id 任务 ID
 * @return void
 */
function wp_ai_delete_task_status(string $task, string $task_id = 'default'): void
{
  $task_id = wp_ai_normalize_task_id($task_id);
  delete_option(wp_ai_get_task_status_option_key($task, $task_id));

  if ($task_id === 'default') {
    delete_option(wp_ai_get_legacy_task_status_option_key($task));
  }
}
