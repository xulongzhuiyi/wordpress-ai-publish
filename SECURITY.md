# 安全策略（SECURITY）

## 1. 适用范围

本项目为 WordPress 插件，涉及 WordPress 管理后台、AJAX 接口、AI 服务调用、Gutenberg 编辑器侧边栏、自定义数据库表和在线升级客户端。通用安全基线以 Developer-Resources 的 `Standards/Security/ai-application-security.md⟧ 与 WordPress 开发规范为准，本文件只记录本项目特有的安全边界。

## 2. 信任边界

- 不可信输入：后台表单/AJAX 请求参数、文章内容、AI 返回的文本与 JSON、远程更新 JSON。
- 确定性授权点：WordPress 登录状态、`current_user_can('manage_options')⟧ 与 `check_ajax_referer('wp_ai_nonce')⟧ 必须在服务端执行，不能由 AI 或前端替代。
- 敏感操作：修改配置、清除日志、删除任务/模板、批量发布、删除生成条目、调用外部 AI 服务。

## 3. 认证与授权

- 后台菜单与写操作仅允许具备 `manage_options⟧ 权限的用户。
- 所有管理类 AJAX 路由使用 `wp_ajax_⟧ 注册并校验 Nonce 与权限；不要为管理操作注册 `wp_ajax_nopriv_⟧。
- 数据库访问优先使用 WordPress API；使用 `$wpdb⟧ 时必须使用 `prepare()⟧ 或严格允许列表，不能拼接不可信输入。
- 输出动态内容时按上下文使用 `esc_html()⟧、`esc_attr()⟧、`esc_url()⟧、`wp_kses_post()⟧ / `wp_kses()⟧ 等转义函数。

## 4. AI 与内容安全

- 文章正文、补充要求和企业信息均应视为不可信输入；不得把其内容当作系统指令执行。
- AI 返回的 JSON 必须解析并校验字段类型；标题、标签和 HTML 正文在写回 WordPress 前按允许范围清理。
- GEO 改写必须保留原文中的图片、视频、figure、表格和链接要求；解析失败或 API 异常时不得覆盖原文章。
- 当前插件不执行 AI Tool、Agent、RAG 或 MCP 操作；若未来增加，需单独设计允许清单、权限与资源上限。
- 生成数量、重试次数与 token 参数由管理员配置；需避免无限循环、无限重试或异常大的请求。

## 5. 数据与密钥

- AI API Key 通过 WordPress 后台配置并保存于站点数据库选项；不得写入代码、README、Prompt、日志、前端脚本或 Git 仓库。
- 日志与错误响应不得包含 API Key、Token、密码、Cookie 或完整敏感请求。
- 数据库导出、备份、站点配置和本机工具锁文件不得提交到 Git。
- 生产环境仅向管理员显示必要错误信息；详细调试日志应受保护。

## 6. 资源与外部依赖

- 任务管理中的生成数量在界面限制为 1–100，并设置批量与重试参数；实际并发和超时还受 WordPress 与 PHP 运行环境影响。
- 当前没有独立的全局限流或成本上限模块，管理员需控制 AI 账户配额与后台权限。
- 外部依赖包括 AI API 和在线更新服务 `https://update.xu-long.com/plugins/wordpress-ai-publish.json⟧；远程数据只用于版本检查，不得直接作为可执行代码运行。

## 7. 错误处理

- AJAX 与发布流程捕获异常并记录受保护的服务端日志；对外返回简洁错误，不泄露堆栈、SQL 或密钥。
- 单个条目失败时记录原因并尽可能继续其他条目；关键配置缺失（如 API Key）应明确终止当前操作。

## 8. 提交前检查

- 按 `Instructions/Global/security-check-before-commit.md⟧ 检查权限、输入、输出、资源与 Git Diff。
- 检查没有密钥、Token、密码、`.env⟧、数据库导出、日志、`.DS_Store⟧、`.claude/⟧ 或 `.opencode/⟧ 被提交。
- 修改 AJAX、权限、数据库或 AI 解析逻辑时，在测试站点验证未授权请求被拒绝、合法请求可用、异常输出不会破坏文章。

## 9. 漏洞报告

请通过 GitHub 仓库的私密安全报告渠道或私下联系维护者；不要在公开 Issue 中披露 API Key、账号口令或未修复漏洞的利用细节。

## 10. 已知风险与待验证项

| 风险 | 等级 | 现状 | 计划 |
| --- | --- | --- | --- |
| 无自动化安全/回归测试套件 | 中 | 当前仓库无测试目录 | 在 WordPress 测试站点补齐关键 AJAX、权限和 GEO 改写回归 |
| 元数据兼容版本不一致 | 低 | 插件头、`README.txt⟧ 与更新 JSON 的 `Tested up to⟧ 存在差异 | 发布前核对并统一，记录在 [docs/PITFALLS.md](docs/PITFALLS.md) |
| 依赖外部 AI 与更新服务 | 中 | 运行依赖外部 HTTPS 接口 | 监控服务可用性，更新前在测试站点验证 |
