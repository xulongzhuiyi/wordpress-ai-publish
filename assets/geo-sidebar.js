/**
 * GEO 文章优化 - Gutenberg 侧边栏插件
 *
 * 提供两个核心功能：
 * 1. GEO 改写 — 选择指令模板 → 填写补充要求 → AI 按 GEO 规则重写文章
 * 2. GEO 检测 — AI 对文章进行各维度质量评分并给出改进建议
 *
 * 依赖：
 *   - wp.plugins, wp.editPost, wp.element, wp.data, wp.components
 *   - wp_ai.ajax_url, wp_ai.nonce
 */
(function (wp) {
  var registerPlugin = wp.plugins.registerPlugin;
  var PluginSidebar = wp.editPost.PluginSidebar;
  var PluginSidebarMoreMenuItem = wp.editPost.PluginSidebarMoreMenuItem;
  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var select = wp.data.select;
  var dispatch = wp.data.dispatch;
  var Button = wp.components.Button;
  var TextareaControl = wp.components.TextareaControl;
  var SelectControl = wp.components.SelectControl;
  var PanelBody = wp.components.PanelBody;
  var Spinner = wp.components.Spinner;
  var Notice = wp.components.Notice;
  var Dashicon = wp.components.Dashicon;
  var __ = wp.i18n.__;

  // ─── 辅助函数 ────────────────────────────────────────────────

  /** 进度条组件 */
  function ScoreBar(props) {
    var score = Math.min(100, Math.max(0, props.score));
    var color = score >= 90 ? '#46b450'
      : score >= 75 ? '#ffb900'
      : score >= 60 ? '#f56e28'
      : '#dc3232';
    return el('div', { style: { marginBottom: '8px' } },
      el('div', { style: { display: 'flex', justifyContent: 'space-between', fontSize: '12px', marginBottom: '2px' } },
        el('span', null, props.label),
        el('span', { style: { fontWeight: 600, color: color } }, score + '/' + (props.max || 100))
      ),
      el('div', {
        style: {
          height: '6px',
          background: '#f0f0f1',
          borderRadius: '3px',
          overflow: 'hidden'
        }
      },
        el('div', {
          style: {
            width: (score / (props.max || 100) * 100) + '%',
            height: '100%',
            background: color,
            borderRadius: '3px',
            transition: 'width 0.5s ease'
          }
        })
      ),
      props.comment ? el('p', { style: { fontSize: '11px', color: '#666', margin: '2px 0 0 0' } }, props.comment) : null
    );
  }

  /** 等级徽章 */
  function GradeBadge(props) {
    var grade = props.grade || 'N/A';
    var colorMap = { A: '#46b450', B: '#ffb900', C: '#f56e28', D: '#dc3232' };
    var bgColor = colorMap[grade] || '#888';
    return el('span', {
      style: {
        display: 'inline-block',
        fontSize: '24px',
        fontWeight: 700,
        color: '#fff',
        background: bgColor,
        borderRadius: '6px',
        padding: '4px 14px',
        marginRight: '8px'
      }
    }, grade);
  }

  /** 列表渲染 */
  function ListBlock(props) {
    if (!props.items || props.items.length === 0) return null;
    var icon = props.icon || 'yes';
    var iconColor = props.iconColor || '#46b450';
    return el('div', { style: { marginTop: '12px' } },
      el('strong', { style: { fontSize: '12px', display: 'block', marginBottom: '4px' } }, props.title),
      el('ul', { style: { margin: 0, padding: 0, listStyle: 'none' } },
        props.items.map(function (item, i) {
          return el('li', {
            key: i,
            style: {
              display: 'flex',
              gap: '6px',
              fontSize: '12px',
              lineHeight: '1.5',
              marginBottom: '4px',
              padding: '4px 6px',
              background: props.bgColor || '#f6f7f7',
              borderRadius: '3px'
            }
          },
            el(Dashicon, { icon: icon, size: 14, style: { color: iconColor, flexShrink: 0, marginTop: '2px' } }),
            el('span', null, item)
          );
        })
      )
    );
  }

  // ─── 主组件 ──────────────────────────────────────────────────

  function GeoRewriteSidebar() {
    // 改写状态
    var _u1 = useState(''), extraReq = _u1[0], setExtraReq = _u1[1];
    var _u2 = useState('default'), selectedTemplate = _u2[0], setSelectedTemplate = _u2[1];
    var _u3 = useState([]), templates = _u3[0], setTemplates = _u3[1];
    var _u4 = useState(false), isRewriteLoading = _u4[0], setRewriteLoading = _u4[1];
    var _u5 = useState(null), rewriteStatus = _u5[0], setRewriteStatus = _u5[1];
    var _u6 = useState('idle'), rewriteStatusType = _u6[0], setRewriteStatusType = _u6[1];

    // 检测状态
    var _u7 = useState(false), isInspectLoading = _u7[0], setInspectLoading = _u7[1];
    var _u8 = useState(null), inspectResult = _u8[0], setInspectResult = _u8[1];
    var _u9 = useState(null), inspectError = _u9[0], setInspectError = _u9[1];

    // 语言
    var siteLang = (typeof wp_ai !== 'undefined' && wp_ai.site_language) ? wp_ai.site_language : '中文(简体)';
    var _u10 = useState(siteLang), selectedLang = _u10[0], setSelectedLang = _u10[1];

    // 组件加载时获取模板列表
    useEffect(function () {
      if (typeof wp_ai === 'undefined') return;
      jQuery.post(wp_ai.ajax_url, {
        action: 'wp_ai_geo_get_templates',
        _ajax_nonce: wp_ai.nonce
      }, function (res) {
        if (res.success && res.data.templates) {
          var list = Object.keys(res.data.templates).map(function (id) {
            var t = res.data.templates[id];
            return {
              label: t.name,
              value: id
            };
          });
          setTemplates(list);
        }
      });
    }, []);

    /** 获取当前文章 ID 和内容 */
    function getPostCheck() {
      if (typeof wp_ai === 'undefined') return { ok: false, msg: __('插件未初始化。', 'wp-ai-publish') };
      var editor = select('core/editor');
      var postId = editor.getCurrentPostId();
      if (!postId || postId === 0) return { ok: false, msg: __('请先保存文章草稿。', 'wp-ai-publish') };
      var content = editor.getEditedPostContent();
      if (!content || content.trim() === '') return { ok: false, msg: __('文章内容为空，请先写草稿。', 'wp-ai-publish') };
      return { ok: true, postId: postId };
    }

    /** 执行 GEO 改写 */
    function handleGeoRewrite() {
      var check = getPostCheck();
      if (!check.ok) { setRewriteStatus(check.msg); setRewriteStatusType('warning'); return; }

      setRewriteLoading(true);
      setRewriteStatus(__('AI 正在优化中，请稍候...', 'wp-ai-publish'));
      setRewriteStatusType('info');

      jQuery.post(wp_ai.ajax_url, {
        action: 'wp_ai_geo_rewrite',
        _ajax_nonce: wp_ai.nonce,
        post_id: check.postId,
        template_id: selectedTemplate,
        extra_requirements: extraReq,
        language: selectedLang
      }, function (res) {
        setRewriteLoading(false);
        if (res.success && res.data.content) {
          var edits = { content: res.data.content, status: 'pending' };
          if (res.data.title) edits.title = res.data.title;
          if (res.data.tags && res.data.tags.length > 0) edits.tags = res.data.tags;
          dispatch('core/editor').editPost(edits);
          var msg = __('✅ GEO 优化完成，状态已设为待审核。', 'wp-ai-publish');
          if (res.data.title) msg += __(' 标题已更新。', 'wp-ai-publish');
          if (res.data.tags && res.data.tags.length > 0) msg += __(' 标签已更新。', 'wp-ai-publish');
          setRewriteStatus(msg);
          setRewriteStatusType('success');
        } else {
          setRewriteStatus(res.data && res.data.message ? res.data.message : __('优化失败，请重试。', 'wp-ai-publish'));
          setRewriteStatusType('error');
        }
      }).fail(function () {
        setRewriteLoading(false);
        setRewriteStatus(__('网络错误，请重试。', 'wp-ai-publish'));
        setRewriteStatusType('error');
      });
    }

    /** 执行 GEO 检测 */
    function handleGeoInspect() {
      var check = getPostCheck();
      if (!check.ok) { setInspectError(check.msg); setInspectResult(null); return; }

      setInspectLoading(true);
      setInspectError(null);
      setInspectResult(null);

      jQuery.post(wp_ai.ajax_url, {
        action: 'wp_ai_geo_inspect',
        _ajax_nonce: wp_ai.nonce,
        post_id: check.postId,
        template_id: selectedTemplate
      }, function (res) {
        setInspectLoading(false);
        if (res.success && res.data.scores) {
          setInspectResult(res.data.scores);
        } else {
          setInspectError(res.data && res.data.message ? res.data.message : __('检测失败，请重试。', 'wp-ai-publish'));
        }
      }).fail(function () {
        setInspectLoading(false);
        setInspectError(__('网络错误，请重试。', 'wp-ai-publish'));
      });
    }

    function onTemplateChange(value) {
      setSelectedTemplate(value);
      setRewriteStatus(null);
      setInspectResult(null);
      setInspectError(null);
    }

    // ─── 渲染检测结果 ──────────────────────────────────────────
    function renderInspectResult() {
      if (isInspectLoading) {
        return el('div', { style: { textAlign: 'center', padding: '20px 0' } },
          el(Spinner, null),
          el('p', { style: { fontSize: '12px', color: '#666' } }, __('AI 正在检测评分中...', 'wp-ai-publish'))
        );
      }
      if (inspectError) {
        return el(Notice, { status: 'error', isDismissible: false }, inspectError);
      }
      if (!inspectResult) return null;

      var r = inspectResult;
      return el('div', null,
        // 总体评分
        el('div', { style: { textAlign: 'center', padding: '12px 0', borderBottom: '1px solid #eee', marginBottom: '12px' } },
          el(GradeBadge, { grade: r.overall_grade }),
          el('span', { style: { fontSize: '28px', fontWeight: 700, color: '#1d2327' } }, r.overall_score),
          el('span', { style: { fontSize: '14px', color: '#888' } }, '/100'),
          r.summary ? el('p', { style: { fontSize: '12px', color: '#666', margin: '4px 0 0 0' } }, r.summary) : null
        ),
        // 各维度评分
        (r.dimensions && r.dimensions.length) ? el('div', null,
          r.dimensions.map(function (d, i) {
            return el(ScoreBar, {
              key: i,
              label: d.name,
              score: d.score,
              max: 100,
              comment: d.comment
            });
          })
        ) : null,
        // 优势
        el(ListBlock, {
          title: __('✅ 优势', 'wp-ai-publish'),
          items: r.strengths,
          icon: 'yes',
          iconColor: '#46b450',
          bgColor: '#edfaef'
        }),
        // 改进建议
        el(ListBlock, {
          title: __('💡 改进建议', 'wp-ai-publish'),
          items: r.improvements,
          icon: 'lightbulb',
          iconColor: '#ffb900',
          bgColor: '#fffbe5'
        }),
        // 严重问题
        (r.critical_issues && r.critical_issues.length) ? el(ListBlock, {
          title: __('🔴 严重问题', 'wp-ai-publish'),
          items: r.critical_issues,
          icon: 'warning',
          iconColor: '#dc3232',
          bgColor: '#fcf0f1'
        }) : null
      );
    }

    // ─── 渲染 ──────────────────────────────────────────────────
    return el(
      wp.element.Fragment,
      null,
      el(PluginSidebarMoreMenuItem, { icon: 'edit', target: 'wp-ai-geo-sidebar' },
        __('GEO 优化', 'wp-ai-publish')
      ),
      el(PluginSidebar, { name: 'wp-ai-geo-sidebar', title: __('GEO 文章优化', 'wp-ai-publish'), icon: 'edit' },
        // ========== 模板选择 + 语言（改写/检测共用） ==========
        el(PanelBody, { title: __('模板与语言', 'wp-ai-publish'), initialOpen: true },
          el(SelectControl, {
            label: __('GEO 指令模板', 'wp-ai-publish'),
            value: selectedTemplate,
            options: templates.length > 0 ? templates : [{ label: __('默认模板', 'wp-ai-publish'), value: 'default' }],
            onChange: onTemplateChange,
            help: __('选择模板以应用对应的改写规则和检测标准。', 'wp-ai-publish')
          }),
          el(SelectControl, {
            label: __('目标语言', 'wp-ai-publish'),
            value: selectedLang,
            options: (typeof wp_ai !== 'undefined' && wp_ai.languages && wp_ai.languages.length > 0)
              ? wp_ai.languages
              : [{ label: siteLang, value: siteLang }],
            onChange: setSelectedLang,
            help: __('AI 将使用此语言生成或改写内容。', 'wp-ai-publish')
          })
        ),

        // ========== GEO 改写 ==========
        el(PanelBody, { title: __('✍️ GEO 改写', 'wp-ai-publish'), initialOpen: true },
          el(TextareaControl, {
            label: __('补充要求（可选）', 'wp-ai-publish'),
            value: extraReq,
            onChange: setExtraReq,
            help: __('例如：语气更专业、增加数据对比等。', 'wp-ai-publish'),
            rows: 3
          }),
          el(Button, {
            isPrimary: true,
            disabled: isRewriteLoading,
            onClick: handleGeoRewrite,
            style: { marginTop: '8px', width: '100%', justifyContent: 'center' }
          },
            isRewriteLoading ? el(Spinner, { style: { margin: '0 6px 0 0' } }) : null,
            isRewriteLoading ? __('优化中...', 'wp-ai-publish') : __('🚀 开始 GEO 优化', 'wp-ai-publish')
          ),
          rewriteStatus ? el('div', { style: { marginTop: '10px' } },
            el(Notice, {
              status: rewriteStatusType === 'error' ? 'error' : (rewriteStatusType === 'warning' ? 'warning' : (rewriteStatusType === 'success' ? 'success' : 'info')),
              isDismissible: true,
              onRemove: function () { setRewriteStatus(null); }
            }, rewriteStatus)
          ) : null
        ),

        // ========== GEO 检测 ==========
        el(PanelBody, { title: __('📊 GEO 检测评分', 'wp-ai-publish'), initialOpen: true },
          el('p', { style: { fontSize: '12px', color: '#666', margin: '0 0 12px 0' } },
            __('AI 将按 GEO 标准对文章进行多维度评分，并给出改进建议。', 'wp-ai-publish')
          ),
          el(Button, {
            isSecondary: true,
            disabled: isInspectLoading,
            onClick: handleGeoInspect,
            style: { width: '100%', justifyContent: 'center' }
          },
            isInspectLoading ? el(Spinner, { style: { margin: '0 6px 0 0' } }) : null,
            isInspectLoading ? __('检测中...', 'wp-ai-publish') : __('📋 开始 GEO 检测', 'wp-ai-publish')
          ),
          (isInspectLoading || inspectResult || inspectError) ? el('div', { style: { marginTop: '12px' } },
            renderInspectResult()
          ) : null
        )
      )
    );
  }

  // 注册插件
  registerPlugin('wp-ai-geo-optimize', {
    icon: 'edit',
    render: GeoRewriteSidebar
  });
})(window.wp);
