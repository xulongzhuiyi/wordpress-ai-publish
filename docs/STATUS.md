# 当前状态

> 更新时间：2026-12-26

## 已完成

- WordPress AI Publish 插件版本 `3.8.1⟧ 已与 GitHub `main⟧ 分支同步。
- 项目仓库已设为公开仓库，许可证切换为 The Unlicense，并添加根目录 `LICENSE⟧。
- 已移除空的嵌套仓库目录，Git 根目录位于 `/Users/xulong/Work/Website/plugins/wordpress-ai-publish⟧。
- 已按 Developer-Resources 项目开发规范建立项目文档入口：`README.md⟧、`AGENTS.md⟧、`CLAUDE.md⟧、`SECURITY.md⟧ 与 `docs/⟧ 下的项目记忆文档。
- 本地 `.DS_Store⟧ 和 `.claude/⟧ 已清理；`.gitignore⟧ 仅保留 `.opencode⟧ 规则。

## 进行中

- 当前任务：无。
- 文档规范化完成后，等待下一次实际代码变更继续维护。

## 下一步

1. 在可用的 WordPress 测试站点执行端到端回归：AI API 配置、任务生成、Cron 发布、Gutenberg GEO 改写与检测、更新检查。
2. 核对并统一发布元数据：插件头 `Tested up to: 6.7⟧ 与 `README.txt⟧ / 更新服务 JSON 的 `6.9.5⟧ 目前不一致。
3. 后续每次发布同时更新插件头版本、`README.txt⟧ 的 `Stable tag⟧ 与 Changelog、更新服务 JSON 和发布包。

## 阻塞项 / 待决定

- 无代码阻塞。
- 端到端功能测试依赖可用的 WordPress 实例和 AI API Key，当前仓库未执行，不能标记为已验证。
- 是否统一 `Tested up to⟧ 为 `6.7⟧ 或 `6.9.5⟧，需要维护者确认。

## 继续前注意事项

- 配置保存在 WordPress 数据库选项 `wp_ai_publish_config⟧，本项目不使用 `.env⟧；禁止把 API Key、数据库导出或本机配置提交到 Git。
- `.gitignore⟧ 当前只忽略 `.opencode⟧；`.DS_Store⟧、`.claude/⟧ 等本地文件需要提交前手动确认不存在。
- 项目已公开并使用 The Unlicense；不要重新加入 GPL 声明或限制性许可证。
- 现有升级客户端缓存远程版本数据一天（`DAY_IN_SECONDS⟧），更新服务变更后不要立即断言发布失败。
