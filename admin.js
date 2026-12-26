jQuery(function ($) {
  const { __ } = wp.i18n;

  var generatePoll = null;
  var publishPoll = null;
  var publishBatchTimer = null;
  var logPoll = null;
  var featuredFrame = null;
  var currentPage = 1;
  var currentOrderBy = 'created_at';
  var currentOrder = 'DESC';
  var resultsTable = null;
  var resultsTableReady = false;
  var resultsResponsiveMode = null;
  var selectedEntryIds = {};
  var toastTimer = null;
  var confirmCallback = null;
  var confirmReturnFocus = null;
  var editorReturnFocus = null;
  var lastLogSnapshot = null;

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function ajax(action, data, done, fail) {
    if (typeof wp_ai === 'undefined' || !wp_ai.ajax_url || !wp_ai.nonce) {
      fail && fail({ message: __('wp_ai 未初始化', 'wp-ai-publish') });
      return;
    }

    $.post(wp_ai.ajax_url, $.extend({ action: action, _ajax_nonce: wp_ai.nonce }, data || {}))
      .done(function (res) {
        if (res && res.success) {
          done && done(res.data || {});
        } else {
          fail && fail(res || {});
        }
      })
      .fail(function (err) {
        fail && fail(err || {});
      });
  }

  function updateMainProgress(done, total) {
    var percent = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
    $('#wp_ai_main_progress').css('width', percent + '%');
    return percent;
  }

  function showToast(message, type) {
    var $host = $('.wp-ai-admin').first();
    if (!$host.length) {
      if (type === 'error') {
        window.alert(message);
      }
      return;
    }
    var $toast = $('#wp_ai_toast');
    if (!$toast.length) {
      $toast = $('<div id="wp_ai_toast" class="wp-ai-toast" role="status" aria-live="polite"></div>').appendTo($host);
    }
    var toastType = type || 'success';
    $toast.removeClass('is-success is-error is-info is-visible').addClass('is-' + toastType).empty();
    $toast.append($('<span class="wp-ai-toast-message"></span>').text(message));
    if (toastType === 'error') {
      $toast.append('<button type="button" class="wp-ai-toast-close" aria-label="' + esc(__('关闭提示', 'wp-ai-publish')) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>');
    }
    $toast.off('click.wpaToast').on('click.wpaToast', '.wp-ai-toast-close', function () {
      clearTimeout(toastTimer);
      $toast.removeClass('is-visible');
    });
    if (window.getComputedStyle) {
      void $toast[0].offsetWidth;
    }
    $toast.addClass('is-visible');
    clearTimeout(toastTimer);
    if (toastType !== 'error') {
      toastTimer = setTimeout(function () {
        $toast.removeClass('is-visible');
      }, 3500);
    }
  }

  function trapFocus($container, event) {
    if (!event || event.key !== 'Tab' || !$container.length) return;
    var $focusable = $container.find('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible');
    if (!$focusable.length) return;
    var first = $focusable.get(0);
    var last = $focusable.get($focusable.length - 1);
    if (!$.contains($container[0], document.activeElement)) {
      event.preventDefault();
      first.focus();
      return;
    }
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function confirmDialog(message, onConfirm, title) {
    var $modal = $('#wp_ai_confirm_modal');
    if (!$modal.length) {
      if (window.confirm(message)) {
        onConfirm && onConfirm();
      }
      return;
    }
    confirmCallback = onConfirm || null;
    confirmReturnFocus = document.activeElement;
    $('#wp_ai_confirm_title').text(title || __('请确认', 'wp-ai-publish'));
    $('#wp_ai_confirm_message').text(message);
    $modal.removeClass('hidden').addClass('flex');
    $('#wp_ai_confirm_cancel').trigger('focus');
  }

  function closeConfirmDialog(accepted) {
    var $modal = $('#wp_ai_confirm_modal');
    if ($modal.length) {
      $modal.addClass('hidden').removeClass('flex');
    }
    var cb = confirmCallback;
    confirmCallback = null;
    if (confirmReturnFocus && confirmReturnFocus.focus) {
      try { confirmReturnFocus.focus(); } catch (err) {}
    }
    confirmReturnFocus = null;
    if (accepted && typeof cb === 'function') {
      cb();
    }
  }

  function normalizeEntry(row) {
    return {
      id: Number(row && row.id ? row.id : 0),
      title: row && row.title ? row.title : '',
      summary: row && row.summary ? row.summary : '',
      category_id: Number(row && row.category_id ? row.category_id : 0),
      category_name: row && row.category_name ? row.category_name : '',
      published: Number(row && row.published ? row.published : 0),
      post_url: row && row.post_url ? row.post_url : '',
      created_at: row && row.created_at ? row.created_at : '',
      article_generated_at: row && row.article_generated_at ? row.article_generated_at : '',
      published_time: row && row.published_time ? row.published_time : '',
      task_id: row && row.task_id ? row.task_id : ''
    };
  }

  function entryStatusBadge(row) {
    var published = Number(row.published || 0) === 1;
    var cls = published ? 'wpa-status-success' : 'wpa-status-neutral';
    var icon = published ? 'fa-circle-check' : 'fa-circle-dot';
    var text = published ? __('已发布', 'wp-ai-publish') : __('未发布', 'wp-ai-publish');
    return '<span class="wpa-status-badge ' + cls + '"><i class="fa-solid ' + icon + '" aria-hidden="true"></i><span>' + esc(text) + '</span></span>';
  }

  function entryActionsCell(cell) {
    var row = cell.getRow().getData();
    var viewLabel = __('查看', 'wp-ai-publish');
    var editLabel = __('编辑', 'wp-ai-publish');
    var deleteLabel = __('删除', 'wp-ai-publish');
    var html = '<div class="wpa-row-actions">';
    if (row.post_url) {
      html += '<a class="wpa-row-action" href="' + esc(row.post_url) + '" target="_blank" rel="noopener noreferrer" aria-label="' + esc(viewLabel) + '" title="' + esc(viewLabel) + '"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span class="wpa-action-label">' + esc(viewLabel) + '</span></a>';
    }
    html += '<button type="button" class="wpa-row-action" data-wp-ai-action="edit" data-id="' + Number(row.id) + '" aria-label="' + esc(editLabel) + '" title="' + esc(editLabel) + '"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span class="wpa-action-label">' + esc(editLabel) + '</span></button>';
    html += '<button type="button" class="wpa-row-action danger" data-wp-ai-action="delete" data-id="' + Number(row.id) + '" aria-label="' + esc(deleteLabel) + '" title="' + esc(deleteLabel) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span class="wpa-action-label">' + esc(deleteLabel) + '</span></button>';
    html += '</div>';
    return html;
  }

  function initResultsTable() {
    if (!document.getElementById('wp_ai_generated_table')) {
      return;
    }
    if (resultsTable) {
      return;
    }
    if (typeof window.Tabulator === 'undefined') {
      $('#wp_ai_generated_table').html('<div class="p-6 text-center text-sm text-[var(--wpa-text-muted)]">' + esc(__('Tabulator 未加载，请检查网络后刷新页面。', 'wp-ai-publish')) + '</div>');
      return;
    }
    resultsTable = new window.Tabulator('#wp_ai_generated_table', {
      layout: 'fitColumns',
      height: '100%',
      index: 'id',
      placeholder: __('暂无生成结果，请点击“立即生成标题摘要”创建条目。', 'wp-ai-publish'),
      columns: [
        {
          title: '',
          titleFormatter: function () {
            return '<input type="checkbox" id="wp_ai_select_all" aria-label="' + esc(__('全选当前页', 'wp-ai-publish')) + '" />';
          },
          field: '__select',
          width: 44,
          hozAlign: 'center',
          headerSort: false,
          formatter: function (cell) {
            var row = cell.getRow().getData();
            var id = Number(row.id);
            var checked = selectedEntryIds[id] ? ' checked' : '';
            return '<input type="checkbox" class="wp-ai-select-entry" data-id="' + id + '" aria-label="' + esc(__('选择该行', 'wp-ai-publish')) + '"' + checked + ' />';
          }
        },
        {
          title: __('标题', 'wp-ai-publish'),
          field: 'title',
          minWidth: 220,
          widthGrow: 2,
          headerSort: false,
          formatter: function (cell) {
            var row = cell.getRow().getData();
            return '<div class="wpa-cell-title">' + esc(cell.getValue()) + '</div><div class="wpa-cell-status-mobile">' + entryStatusBadge(row) + '</div>';
          }
        },
        {
          title: __('摘要', 'wp-ai-publish'),
          field: 'summary',
          minWidth: 180,
          widthGrow: 1.5,
          headerSort: false,
          formatter: function (cell) {
            return '<div class="wpa-cell-summary">' + esc(cell.getValue()) + '</div>';
          }
        },
        { title: __('分类', 'wp-ai-publish'), field: 'category_name', width: 120, headerSort: false },
        {
          title: __('状态', 'wp-ai-publish'),
          field: 'published',
          width: 110,
          headerSort: false,
          formatter: function (cell) {
            return entryStatusBadge(cell.getRow().getData());
          }
        },
        {
          title: __('生成标题时间', 'wp-ai-publish'),
          field: 'created_at',
          width: 150,
          headerSort: false,
          formatter: function (cell) {
            return '<span class="wpa-cell-muted">' + esc(cell.getValue() || '—') + '</span>';
          }
        },
        {
          title: __('生成正文时间', 'wp-ai-publish'),
          field: 'article_generated_at',
          width: 150,
          headerSort: false,
          formatter: function (cell) {
            return '<span class="wpa-cell-muted">' + esc(cell.getValue() || '—') + '</span>';
          }
        },
        {
          title: __('发布时间', 'wp-ai-publish'),
          field: 'published_time',
          width: 150,
          headerSort: false,
          formatter: function (cell) {
            return '<span class="wpa-cell-muted">' + esc(cell.getValue() || '—') + '</span>';
          }
        },
        {
          title: __('操作', 'wp-ai-publish'),
          field: '__actions',
          width: 200,
          minWidth: 200,
          headerSort: false,
          formatter: entryActionsCell
        }
      ]
    });

    resultsTable.on('tableBuilt', function () {
      resultsTableReady = true;
      applyResponsiveColumns();
    });

    resultsTable.on('cellClick', function (e, cell) {
      var target = e ? e.target : null;
      if (!target || !target.closest) return;
      var actionBtn = target.closest('[data-wp-ai-action]');
      if (!actionBtn) return;
      var row = cell.getRow().getData();
      var action = actionBtn.getAttribute('data-wp-ai-action');
      if (action === 'edit') openEntryEditor(row);
      if (action === 'delete') deleteEntryWithConfirm(row);
    });

    window.wpAiResultsUi = {
      toggleColumn: function (field) {
        if (resultsTable) resultsTable.toggleColumn(field);
      }
    };

    $('#wp_ai_generated_table').on('change', '#wp_ai_select_all', function () {
      var checked = !!this.checked;
      selectedEntryIds = {};
      resultsTable.getRows().forEach(function (row) {
        var id = Number(row.getData().id);
        if (checked) selectedEntryIds[id] = true;
        var el = row.getElement();
        if (el) {
          var cb = el.querySelector('.wp-ai-select-entry');
          if (cb) cb.checked = checked;
          el.classList.toggle('tabulator-selected', checked);
        }
      });
    });

    $('#wp_ai_generated_table').on('change', '.wp-ai-select-entry', function () {
      var id = Number($(this).data('id'));
      var checked = !!this.checked;
      if (checked) selectedEntryIds[id] = true; else delete selectedEntryIds[id];
      var row = resultsTable.getRow(id);
      if (row && row.getElement()) {
        row.getElement().classList.toggle('tabulator-selected', checked);
      }
      var total = resultsTable.getRows().length;
      var selectedCount = 0;
      resultsTable.getRows().forEach(function (r) {
        if (selectedEntryIds[Number(r.getData().id)]) selectedCount++;
      });
      $('#wp_ai_select_all').prop('checked', total > 0 && selectedCount === total);
    });

  }

  function applyResponsiveColumns() {
    if (!resultsTable || !resultsTableReady) return;
    var mode = window.innerWidth >= 768 ? 'desktop' : 'mobile';
    if (mode === resultsResponsiveMode) return;
    resultsResponsiveMode = mode;
    var isDesktop = mode === 'desktop';

    ['summary', 'category_name', 'published', 'created_at', 'article_generated_at', 'published_time'].forEach(function (field) {
      try {
        if (isDesktop) resultsTable.showColumn(field); else resultsTable.hideColumn(field);
      } catch (err) {}
    });

    var titleColumn = resultsTable.getColumn('title');
    if (titleColumn && titleColumn.updateDefinition) {
      titleColumn.updateDefinition(isDesktop ? { minWidth: 220, widthGrow: 2 } : { minWidth: 110, widthGrow: 2 });
    }
    var actionColumn = resultsTable.getColumn('__actions');
    if (actionColumn && actionColumn.updateDefinition) {
      actionColumn.updateDefinition(isDesktop ? { width: 200, minWidth: 200 } : { width: 148, minWidth: 148 });
    }
    if (resultsTable.redraw) resultsTable.redraw();
  }

  function openEntryEditor(row) {
    editorReturnFocus = document.activeElement;
    $('#wp_ai_edit_entry_id').val(Number(row.id || 0));
    $('#wp_ai_edit_title').val(row.title || '');
    $('#wp_ai_edit_summary').val(row.summary || '');
    var $sel = $('#wp_ai_edit_category').empty();
    $sel.append('<option value="">' + esc(__('(未分配)', 'wp-ai-publish')) + '</option>');
    (wp_ai.categories || []).forEach(function (c) {
      var selected = (Number(row.category_id || 0) === Number(c.id) || row.category_name === c.name) ? ' selected' : '';
      $sel.append('<option value="' + esc(c.name) + '" data-id="' + Number(c.id) + '"' + selected + '>' + esc(c.name) + '</option>');
    });
    $('#wp_ai_entry_editor').removeClass('hidden');
    $('#wp_ai_edit_title').trigger('focus');
  }

  function closeEntryEditor() {
    $('#wp_ai_entry_editor').addClass('hidden');
    if (editorReturnFocus && editorReturnFocus.focus) {
      try { editorReturnFocus.focus(); } catch (err) {}
    }
    editorReturnFocus = null;
  }

  function saveEntryEditor() {
    var activeTaskId = $('#wp_ai_active_task_id').val() || '';
    var entry = {
      id: Number($('#wp_ai_edit_entry_id').val() || 0),
      title: $('#wp_ai_edit_title').val(),
      summary: $('#wp_ai_edit_summary').val(),
      category_name: $('#wp_ai_edit_category').val(),
      category_id: Number($('#wp_ai_edit_category option:selected').data('id') || 0),
      task_id: activeTaskId
    };
    ajax('wp_ai_save_entry', { entry: entry, task_id: activeTaskId }, function () {
      closeEntryEditor();
      refreshEntries();
      showToast(__('已保存生成结果', 'wp-ai-publish'), 'success');
    }, function (err) {
      var msg = __('保存失败', 'wp-ai-publish');
      if (err && err.data && err.data.message) msg += ': ' + err.data.message;
      else if (err && err.message) msg += ': ' + err.message;
      showToast(msg, 'error');
    });
  }

  function deleteEntryWithConfirm(row) {
    confirmDialog(__('确定删除该条目吗？', 'wp-ai-publish'), function () {
      ajax('wp_ai_delete_entry', { id: Number(row.id) }, function () {
        refreshEntries();
        showToast(__('已删除生成结果', 'wp-ai-publish'), 'success');
      }, function () {
        showToast(__('删除失败', 'wp-ai-publish'), 'error');
      });
    }, __('删除生成结果', 'wp-ai-publish'));
  }

  function initTabs() {
    var $tabs = $('.nav-tab-wrapper .nav-tab[href^="#tab-"]');
    var $active = $tabs.filter('.nav-tab-active').first();

    $('.wp-ai-tab-content').hide();
    if ($active.length) {
      $($active.attr('href')).show();
    } else if ($tabs.length) {
      $tabs.first().addClass('nav-tab-active');
      $($tabs.first().attr('href')).show();
    }

    $(document).on('click', '.nav-tab-wrapper .nav-tab[href^="#tab-"]', function (e) {
      e.preventDefault();

      var target = $(this).attr('href');
      if (!target || !$(target).length) {
        return;
      }

      $tabs.removeClass('nav-tab-active');
      $(this).addClass('nav-tab-active');
      $('.wp-ai-tab-content').hide();
      $(target).show();

      if (target === '#tab-log') {
        refreshLog();
        startLogPolling();
      } else {
        stopLogPolling();
      }
    });
  }

  function refreshEntries() {
    if ($('#wp_ai_generated_table').length && !resultsTable) {
      initResultsTable();
    }
    var perPage = $('#wp_ai_per_page').length ? parseInt($('#wp_ai_per_page').val(), 10) : 20;
    var filterCategory = $('#wp_ai_filter_category').length ? $('#wp_ai_filter_category').val() : '';
    var filterStatus = $('#wp_ai_filter_status').length ? $('#wp_ai_filter_status').val() : '';
    var activeTaskId = $('#wp_ai_active_task_id').val() || '';
    if ($('#wp_ai_sort_by').length) {
      currentOrderBy = $('#wp_ai_sort_by').val() || currentOrderBy;
    }
    if ($('#wp_ai_sort_order').length) {
      currentOrder = $('#wp_ai_sort_order').val() || currentOrder;
    }

    ajax('wp_ai_get_entries', {
      page: currentPage,
      per_page: perPage,
      task_id: activeTaskId,
      filter_category: filterCategory,
      filter_status: filterStatus,
      orderby: currentOrderBy,
      order: currentOrder
    }, function (res) {
      var rows = [];
      var total = 0;
      var totalPages = 1;

      if (res && res.entries !== undefined) {
        rows = res.entries || [];
        total = res.total || 0;
        totalPages = res.total_pages || 1;
        currentPage = parseInt(res.page, 10) || 1;
      } else if (Array.isArray(res)) {
        rows = res;
        total = rows.length;
      }

      var normalized = rows.map(normalizeEntry);
      selectedEntryIds = {};
      if (resultsTable) {
        resultsTable.replaceData(normalized);
      } else if ($('#wp_ai_generated_table').length) {
        $('#wp_ai_generated_table').html('<div class="p-6 text-center text-sm text-[var(--wpa-text-muted)]">' + esc(__('表格组件尚未准备好，请刷新页面重试。', 'wp-ai-publish')) + '</div>');
      }

      $('#wp_ai_total_items').text(total + ' ' + __('个项目', 'wp-ai-publish'));
      $('#wp_ai_total_pages').text(totalPages);
      $('#wp_ai_current_page').val(currentPage);
      $('#wp_ai_prev_page, .wp-ai-page-btn[data-page="1"]').prop('disabled', currentPage <= 1);
      $('#wp_ai_next_page, #wp_ai_last_page').prop('disabled', currentPage >= totalPages);
      $('#wp_ai_last_page').data('page', totalPages);
      $('#wp_ai_select_all').prop('checked', false);
    }, function (err) {
      var msg = __('加载生成结果失败', 'wp-ai-publish');
      if (err && err.data && err.data.message) msg += ': ' + err.data.message;
      showToast(msg, 'error');
    });
  }

  function pollGenerateStatus() {
    var activeTaskId = $('#wp_ai_active_task_id').val() || '';
    ajax('wp_ai_get_generate_status', { task_id: activeTaskId }, function (status) {
      var percent = updateMainProgress(Number(status.done || 0), Number(status.total || 0));
      var txt = status.message || __('空闲', 'wp-ai-publish');
      if (Number(status.total || 0) > 0) {
        txt += ' (' + Number(status.done || 0) + '/' + Number(status.total || 0) + ', ' + percent + '%)';
      }
      $('#wp_ai_task_status_msg').text(txt);
      if (!status.running) {
        stopGeneratePolling();
        refreshEntries();
      }
    });
  }

  function startGeneratePolling() {
    stopGeneratePolling();
    generatePoll = setInterval(pollGenerateStatus, 1500);
    pollGenerateStatus();
  }

  function stopGeneratePolling() {
    if (generatePoll) {
      clearInterval(generatePoll);
      generatePoll = null;
    }
  }

  function pollPublishStatus() {
    var activeTaskId = $('#wp_ai_active_task_id').val() || '';
    ajax('wp_ai_get_publish_status', { task_id: activeTaskId }, function (status) {
      var percent = updateMainProgress(Number(status.done || 0), Number(status.total || 0));
      var txt = status.message || __('空闲', 'wp-ai-publish');
      if (Number(status.total || 0) > 0) {
        txt += ' (' + Number(status.done || 0) + '/' + Number(status.total || 0) + ', ' + percent + '%)';
      }
      $('#wp_ai_task_status_msg').text(txt);
      if (!status.running) {
        stopPublishPolling();
        refreshEntries();
      }
    });
  }

  function startPublishPolling() {
    stopPublishPolling();
    publishPoll = setInterval(pollPublishStatus, 1500);
    pollPublishStatus();
  }

  function stopPublishPolling() {
    if (publishPoll) {
      clearInterval(publishPoll);
      publishPoll = null;
    }
  }

  function clearPublishBatchTimer() {
    if (publishBatchTimer) {
      clearTimeout(publishBatchTimer);
      publishBatchTimer = null;
    }
  }

  function parseLogLine(line) {
    var raw = String(line == null ? '' : line);
    var match = raw.match(/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+([\s\S]*)$/);
    var time = match ? match[1] : '';
    var message = match ? match[2] : raw;
    var level = 'INFO';
    if (message.indexOf('[ERROR]') !== -1) level = 'ERROR';
    else if (message.indexOf('[WARNING]') !== -1) level = 'WARNING';
    else if (message.indexOf('[DEBUG]') !== -1) level = 'DEBUG';
    else if (message.indexOf('[INFO]') !== -1) level = 'INFO';

    var module = 'other';
    var moduleLabel = __('其他', 'wp-ai-publish');
    if (message.indexOf('[geo]') !== -1 || message.indexOf('[geo-ajax]') !== -1 || message.indexOf('[geo-sidebar]') !== -1) {
      module = 'geo'; moduleLabel = __('GEO', 'wp-ai-publish');
    } else if (message.indexOf('[core]') !== -1) {
      module = 'core'; moduleLabel = __('核心', 'wp-ai-publish');
    } else if (message.indexOf('[CRON]') !== -1) {
      module = 'cron'; moduleLabel = __('定时', 'wp-ai-publish');
    } else if (message.indexOf('[config]') !== -1) {
      module = 'config'; moduleLabel = __('配置', 'wp-ai-publish');
    } else if (message.indexOf('[admin-menu]') !== -1) {
      module = 'admin'; moduleLabel = __('界面', 'wp-ai-publish');
    }

    var summary = message.replace(/^(\[(?:ERROR|WARNING|DEBUG|INFO|CRON|geo|geo-ajax|geo-sidebar|core|config|admin-menu)\]\s*)+/i, '').trim();
    return { time: time, level: level, module: module, moduleLabel: moduleLabel, summary: summary, raw: raw };
  }

  function renderLogRows(logs) {
    var $list = $('#wp_ai_log_list');
    if (!$list.length) return;

    var openRaw = {};
    $list.find('details.wpa-log-row[open] pre').each(function () {
      openRaw[$(this).text()] = true;
    });

    logs = logs || [];
    if (!logs.length) {
      $list.html('<div class="p-8 text-center"><div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[var(--wpa-surface-muted)] text-[var(--wpa-text-muted)]"><i class="fa-solid fa-terminal text-lg" aria-hidden="true"></i></div><h2 class="mt-3 text-base font-semibold text-[var(--wpa-text)]">' + esc(__('暂无运行日志', 'wp-ai-publish')) + '</h2><p class="mt-1 text-sm text-[var(--wpa-text-secondary)]">' + esc(__('开启详细日志并执行任务后，日志会显示在这里。', 'wp-ai-publish')) + '</p></div>');
      return;
    }

    var html = '';
    logs.forEach(function (line) {
      var entry = parseLogLine(line);
      var badgeClass = 'wpa-status-info';
      var icon = 'fa-circle-info';
      if (entry.level === 'ERROR') { badgeClass = 'wpa-status-error'; icon = 'fa-circle-exclamation'; }
      else if (entry.level === 'WARNING') { badgeClass = 'wpa-status-warning'; icon = 'fa-triangle-exclamation'; }
      else if (entry.level === 'DEBUG') { badgeClass = 'wpa-status-neutral'; icon = 'fa-bug'; }

      html += '<details class="wpa-log-row" data-level="' + esc(entry.level) + '">';
      html += '<summary>';
      html += '<span class="font-mono text-xs tabular-nums text-[var(--wpa-text-secondary)]">' + esc(entry.time || '—') + '</span>';
      html += '<span class="wpa-status-badge w-fit ' + badgeClass + '"><i class="fa-solid ' + icon + '" aria-hidden="true"></i><span>' + esc(entry.level) + '</span></span>';
      html += '<span class="w-fit rounded-full bg-[var(--wpa-surface-muted)] px-2.5 py-1 text-xs font-semibold text-[var(--wpa-text-secondary)]">' + esc(entry.moduleLabel) + '</span>';
      html += '<span class="text-sm leading-6 text-[var(--wpa-text)]">' + esc(entry.summary) + '</span>';
      html += '<span class="wpa-log-chevron"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>';
      html += '</summary>';
      html += '<div class="wpa-log-detail"><pre>' + esc(entry.raw) + '</pre></div>';
      html += '</details>';
    });
    $list.html(html);

    $list.find('details.wpa-log-row').each(function () {
      var raw = $(this).find('pre').text();
      if (openRaw[raw]) this.open = true;
    });
  }

  function refreshLog() {
    var filters = {};
    var params = new URLSearchParams(window.location.search);
    ['show_geo','show_cron','show_config','show_admin','show_core','show_other'].forEach(function (k) {
      var v = params.get(k);
      if (v !== null) filters[k] = parseInt(v, 10) ? 1 : 0;
    });
    var data = Object.keys(filters).length ? { filters: filters } : {};
    ajax('wp_ai_get_log', data, function (logs) {
      logs = logs || [];
      var snapshot = logs.join('\n');
      $('#wp_ai_log').val(snapshot);
      if (snapshot === lastLogSnapshot && $('#wp_ai_log_list').children().length) {
        return;
      }
      lastLogSnapshot = snapshot;
      renderLogRows(logs);
    });
  }

  function startLogPolling() {
    stopLogPolling();
    logPoll = setInterval(refreshLog, 3000);
  }

  function stopLogPolling() {
    if (logPoll) {
      clearInterval(logPoll);
      logPoll = null;
    }
  }

  function initGenerateControls() {
    $('#wp_ai_generate_start').on('click', function () {
      var $btn = $(this);
      var count = Number($('#generation_count').val() || 10);

      if (count < 1) {
        showToast(__('数量必须大于 0', 'wp-ai-publish'), 'error');
        return;
      }

      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      if (!activeTaskId) {
        showToast(__('请先选择一个任务', 'wp-ai-publish'), 'error');
        return;
      }

      $btn.prop('disabled', true).addClass('updating-message');
      $('#wp_ai_task_status_msg').text(__('生成已开始...', 'wp-ai-publish'));
      $('#wp_ai_progress_wrap').removeClass('hidden');
      $('#wp_ai_main_progress').css('width', '0%');
      startGeneratePolling();

      ajax('wp_ai_generate', {
        generation_count: count,
        task_id: activeTaskId,
        prompt_template_id: $('#wp_ai_prompt_template_id').length ? $('#wp_ai_prompt_template_id').val() : 'default'
      }, function (data) {
        $btn.prop('disabled', false).removeClass('updating-message');
        var msg = data.stopped ? __('生成已停止', 'wp-ai-publish') : (__('生成已完成，已保存', 'wp-ai-publish') + Number(data.saved || 0) + __('条', 'wp-ai-publish'));
        $('#wp_ai_task_status_msg').text(msg);
        showToast(msg, 'success');
        pollGenerateStatus();
      }, function (err) {
        $btn.prop('disabled', false).removeClass('updating-message');
        var msg = __('生成失败', 'wp-ai-publish');
        if (err && err.data && err.data.message) {
          msg += ' ' + err.data.message;
        } else if (err && err.responseText) {
          msg += ' ' + err.responseText;
        }
        $('#wp_ai_task_status_msg').text(msg);
        showToast(msg, 'error');
        stopGeneratePolling();
        $('#wp_ai_progress_wrap').addClass('hidden');
      });
    });

    $('#wp_ai_generate_stop').on('click', function () {
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      ajax('wp_ai_stop_generate', { task_id: activeTaskId }, function () {
        $('#wp_ai_task_status_msg').text(__('正在停止生成...', 'wp-ai-publish'));
      });
    });
  }

  function initPublishControls() {
    $('#wp_ai_publish_start').on('click', function () {
      var $btn = $(this);
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      if (!activeTaskId) {
        showToast(__('请先选择一个任务', 'wp-ai-publish'), 'error');
        return;
      }

      $btn.prop('disabled', true).addClass('updating-message');
      $('#wp_ai_task_status_msg').text(__('正在发布...', 'wp-ai-publish'));
      $('#wp_ai_progress_wrap').removeClass('hidden');
      $('#wp_ai_main_progress').css('width', '0%');
      startPublishPolling();
      clearPublishBatchTimer();

      function finishPublishRun(message, shouldPollOnce) {
        clearPublishBatchTimer();
        $btn.prop('disabled', false).removeClass('updating-message');
        $('#wp_ai_task_status_msg').text(message);
        if (shouldPollOnce) {
          pollPublishStatus();
        }
      }

      function scheduleNextBatch() {
        clearPublishBatchTimer();
        publishBatchTimer = setTimeout(function () {
          publishBatchTimer = null;
          runBatch();
        }, 2000);
      }

      function runBatch() {
        ajax('wp_ai_publish_entries', { task_id: activeTaskId }, function (data) {
          if (data && data.is_done) {
            finishPublishRun(__('发布已完成', 'wp-ai-publish'), true);
            return;
          }

          var msg = __('已发布 ', 'wp-ai-publish') + (data.published || 0) + __(' 条，继续发布中...', 'wp-ai-publish');
          $('#wp_ai_task_status_msg').text(msg);
          scheduleNextBatch();
        }, function () {
          finishPublishRun(__('发布失败', 'wp-ai-publish'), false);
          showToast(__('发布失败', 'wp-ai-publish'), 'error');
          stopPublishPolling();
        });
      }

      runBatch();
    });

    $('#wp_ai_task_stop').on('click', function () {
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      clearPublishBatchTimer();
      $('#wp_ai_publish_start').prop('disabled', false).removeClass('updating-message');
      ajax('wp_ai_stop_generate', { task_id: activeTaskId }, function () {
        ajax('wp_ai_stop_publish', { task_id: activeTaskId }, function () {
          $('#wp_ai_task_status_msg').text(__('正在停止任务...', 'wp-ai-publish'));
        });
      });
    });
  }

  function initTableActions() {
    $('#wp_ai_entry_editor_close, #wp_ai_edit_cancel, #wp_ai_entry_editor_overlay').on('click', closeEntryEditor);
    $('#wp_ai_edit_save').on('click', saveEntryEditor);
    $('#wp_ai_confirm_overlay').on('click', function () { closeConfirmDialog(false); });
    $('#wp_ai_confirm_cancel').on('click', function () { closeConfirmDialog(false); });
    $('#wp_ai_confirm_ok').on('click', function () { closeConfirmDialog(true); });

    $(document).on('keydown.wpaModal', function (e) {
      var $confirm = $('#wp_ai_confirm_modal');
      var $editor = $('#wp_ai_entry_editor');
      if (e.key === 'Tab') {
        if ($confirm.length && !$confirm.hasClass('hidden')) {
          trapFocus($confirm, e);
        } else if ($editor.length && !$editor.hasClass('hidden')) {
          trapFocus($editor, e);
        }
        return;
      }
      if (e.key !== 'Escape') return;
      if ($confirm.length && !$confirm.hasClass('hidden')) {
        closeConfirmDialog(false);
        return;
      }
      if ($editor.length && !$editor.hasClass('hidden')) {
        closeEntryEditor();
      }
    });
  }

  function initCategoryControls() {
    // populate dropdown with categories not already in table
    function refreshCatSelect() {
      var $sel = $('#wp-ai-add-cat-select');
      $sel.empty().append('<option value="">' + esc(__('--选择分类--', 'wp-ai-publish')) + '</option>');
      (wp_ai.categories || []).forEach(function (c) {
        // skip if already present
        if ($('#wp-ai-categories-table tbody tr[data-name="' + esc(c.name) + '"]').length) {
          return;
        }
        $sel.append('<option value="' + esc(c.name) + '" data-id="' + esc(c.id) + '">' + esc(c.name) + '</option>');
      });
    }

    $('#wp-ai-add-cat-button').on('click', function () {
      var $sel = $('#wp-ai-add-cat-select');
      var name = $sel.val();
      if (!name) return;
      var id = $sel.find('option:selected').data('id') || '';
      var prefix = $('#wp_ai_current_task_prefix').val() || 'wp_ai_publish_config[categories]';

      // append row
      var row = '<tr data-name="' + esc(name) + '">' +
        '<td>' + esc(name) + '<input type="hidden" name="' + prefix + '[' + esc(name) + '][id]" value="' + esc(id) + '"></td>' +
        '<td><input type="number" name="' + prefix + '[' + esc(name) + '][weight]" value="1" class="small-text"></td>' +
        '<td><textarea name="' + prefix + '[' + esc(name) + '][keywords]" class="large-text" rows="4">' + esc(name) + '</textarea><p class="description">' + esc(__('支持输入更长内容，可使用逗号或换行分隔多个关键词。', 'wp-ai-publish')) + '</p></td>' +
        '<td><button type="button" class="button button-small wp-ai-remove-cat wpa-danger-button">' + esc(__('删除', 'wp-ai-publish')) + '</button></td>' +
        '</tr>';
      $('#wp-ai-categories-table tbody').append(row);
      refreshCatSelect();
    });

    $('#wp-ai-categories-table').on('click', '.wp-ai-remove-cat', function () {
      $(this).closest('tr').remove();
      refreshCatSelect();
    });

    // initial population
    refreshCatSelect();
  }

  function initMediaPicker() {
    $('#select_featured_images').on('click', function (e) {
      e.preventDefault();

      if (featuredFrame) {
        featuredFrame.open();
        return;
      }

      featuredFrame = wp.media({
        title: __('选择特色图片', 'wp-ai-publish'),
        library: { type: 'image' },
        multiple: true
      });

      featuredFrame.on('select', function () {
        var selection = featuredFrame.state().get('selection');
        var $preview = $('#featured_images_preview');

        // 读取已有的图片 ID，避免重复插入
        var existingIds = $('#featured_image_ids').val().split(',').filter(Boolean).map(String);

        selection.each(function (attachment) {
          var a = attachment.toJSON();
          var idStr = String(a.id);

          // 跳过已经存在的图片，避免重复
          if (existingIds.indexOf(idStr) !== -1) {
            return;
          }

          existingIds.push(idStr);
          var thumb = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url;
          var html = '<div class="wp-ai-featured-image-item">';
          html += '<img src="' + esc(thumb) + '" alt="" />';
          html += '<button type="button" class="wp-ai-remove-featured-image" data-id="' + a.id + '" aria-label="' + esc(__('移除特色图片', 'wp-ai-publish')) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
          html += '</div>';
          $preview.append(html);
        });

        $('#featured_image_ids').val(existingIds.join(','));
      });

      featuredFrame.open();
    });

    $('#featured_images_preview').on('click', '.wp-ai-remove-featured-image', function () {
      var idToRemove = $(this).data('id');
      $(this).parent().remove();
      var currentIds = $('#featured_image_ids').val().split(',').filter(Boolean);
      var newIds = currentIds.filter(function (id) { return String(id) !== String(idToRemove); });
      $('#featured_image_ids').val(newIds.join(','));
    });
  }

  function initLogControls() {
    $('#wp_ai_clear_log').on('click', function () {
      confirmDialog(__('确定要清除所有运行日志吗？', 'wp-ai-publish'), function () {
        ajax('wp_ai_clear_log', {}, function () {
          lastLogSnapshot = '';
          $('#wp_ai_log').val('');
          renderLogRows([]);
          showToast(__('已清除运行日志', 'wp-ai-publish'), 'success');
        }, function () {
          showToast(__('清除日志失败', 'wp-ai-publish'), 'error');
        });
      }, __('清除运行日志', 'wp-ai-publish'));
    });
  }

  function initTablePaginationAndBulk() {
    $('#wp_ai_prev_page').on('click', function () {
      if (currentPage > 1) {
        currentPage--;
        refreshEntries();
      }
    });

    $('#wp_ai_next_page').on('click', function () {
      var totalPages = parseInt($('#wp_ai_total_pages').text(), 10) || 1;
      if (currentPage < totalPages) {
        currentPage++;
        refreshEntries();
      }
    });

    $('#wp_ai_first_page').on('click', function () {
      if (currentPage !== 1) {
        currentPage = 1;
        refreshEntries();
      }
    });

    $('#wp_ai_last_page').on('click', function () {
      var lastPage = $(this).data('page') || 1;
      if (currentPage !== lastPage) {
        currentPage = lastPage;
        refreshEntries();
      }
    });

    $('#wp_ai_current_page').on('change', function () {
      var p = parseInt($(this).val(), 10);
      var totalPages = parseInt($('#wp_ai_total_pages').text(), 10) || 1;
      if (!isNaN(p) && p >= 1 && p <= totalPages) {
        currentPage = p;
        refreshEntries();
      } else {
        $(this).val(currentPage);
      }
    });

    $('#wp_ai_per_page').on('change', function () {
      currentPage = 1;
      refreshEntries();
    });

    $('#wp_ai_do_filter').on('click', function () {
      currentPage = 1;
      refreshEntries();
    });

    $('#wp_ai_reset_filter').on('click', function () {
      $('#wp_ai_filter_category').val('');
      $('#wp_ai_filter_status').val('');
      $('#wp_ai_sort_by').val('created_at');
      $('#wp_ai_sort_order').val('DESC');
      currentOrderBy = 'created_at';
      currentOrder = 'DESC';
      currentPage = 1;
      refreshEntries();
    });

    $('#wp_ai_sort_by, #wp_ai_sort_order').on('change', function () {
      currentOrderBy = $('#wp_ai_sort_by').val() || 'created_at';
      currentOrder = $('#wp_ai_sort_order').val() || 'DESC';
      currentPage = 1;
      refreshEntries();
    });

    $('#wp_ai_do_bulk_action').on('click', function () {
      var action = $('#wp_ai_bulk_action').val();
      if (action !== 'delete') {
        showToast(__('请选择批量操作项', 'wp-ai-publish'), 'error');
        return;
      }

      var ids = Object.keys(selectedEntryIds).map(function (id) { return Number(id); }).filter(function (id) { return id > 0; });
      if (!ids.length) {
        showToast(__('请先勾选要删除的行', 'wp-ai-publish'), 'error');
        return;
      }

      confirmDialog(__('确定要批量删除这 ', 'wp-ai-publish') + ids.length + __(' 个条目吗？', 'wp-ai-publish'), function () {
        ajax('wp_ai_bulk_delete_entries', { ids: ids }, function () {
          refreshEntries();
          showToast(__('已批量删除 ', 'wp-ai-publish') + ids.length + __(' 个条目', 'wp-ai-publish'), 'success');
        }, function () {
          showToast(__('批量删除失败', 'wp-ai-publish'), 'error');
        });
      }, __('批量删除', 'wp-ai-publish'));
    });
  }

  function initDailyTimeControls() {
    $('#wp-ai-add-time').on('click', function () {
      var $container = $('#daily-post-times-container');
      var $rows = $container.find('.daily-time-row');
      var $template = $rows.first().clone();
      $template.find('input[type="time"]').val('');
      $container.append($template);
    });

    $('#daily-post-times-container').on('click', '.wp-ai-remove-time', function () {
      var $row = $(this).closest('.daily-time-row');
      if ($('#daily-post-times-container .daily-time-row').length > 1) {
        $row.remove();
      } else {
        $row.find('input[type="time"]').val('');
      }
    });
  }

  function initTaskActions() {
    $('.wp-ai-delete-task').on('click', function () {
      var id = $(this).data('id');
      confirmDialog(__('确定删除该任务吗？其生成的结果也将失去关联。', 'wp-ai-publish'), function () {
        ajax('wp_ai_delete_task', { task_id: id }, function () {
          $('.wpa-task-item').filter(function () {
            return $(this).find('.wp-ai-delete-task[data-id="' + id + '"]').length > 0;
          }).fadeOut(160, function () { $(this).remove(); });
          showToast(__('已删除任务', 'wp-ai-publish'), 'success');
        }, function (err) {
          var msg = __('删除任务失败', 'wp-ai-publish');
          if (err && err.data && err.data.message) msg += ': ' + err.data.message;
          else if (err && err.message) msg += ': ' + err.message;
          showToast(msg, 'error');
        });
      }, __('删除任务', 'wp-ai-publish'));
    });

    // 发布频率字段显隐由 Alpine x-show 处理。

    $('#wp_ai_active_task_id').on('change', function () {
      var val = $(this).val();
      if (val) {
        $('#wp_ai_task_controls, #wp_ai_results_container').removeClass('hidden');
        currentPage = 1;
        refreshEntries();
      } else {
        $('#wp_ai_task_controls, #wp_ai_results_container').addClass('hidden');
      }
    });

    $(document).on('click', '.wp-ai-toggle-pause-task', function () {
      var id = $(this).data('id');
      ajax('wp_ai_toggle_task_pause', { task_id: id }, function () {
        window.location.href = window.location.href;
      }, function (err) {
        var msg = __('操作失败', 'wp-ai-publish');
        if (err && err.data && err.data.message) msg += ': ' + err.data.message;
        else if (err && err.message) msg += ': ' + err.message;
        showToast(msg, 'error');
      });
    });
  }

  function initScheduleTimeRange() {
    function syncHidden() {
      var startDate = $('.wp-ai-schedule-start-date').val();
      var startTime = $('.wp-ai-schedule-start-time').val();
      var endDate = $('.wp-ai-schedule-end-date').val();
      var endTime = $('.wp-ai-schedule-end-time').val();
      $('.wp-ai-schedule-start-hidden').val((startDate && startTime) ? startDate + ' ' + startTime : '');
      $('.wp-ai-schedule-end-hidden').val((endDate && endTime) ? endDate + ' ' + endTime : '');
    }

    $('.wp-ai-schedule-start-date, .wp-ai-schedule-start-time, .wp-ai-schedule-end-date, .wp-ai-schedule-end-time')
      .on('change', syncHidden);

    $('form').on('submit', function () {
      syncHidden();
      var startVal = $('.wp-ai-schedule-start-hidden').val();
      var endVal = $('.wp-ai-schedule-end-hidden').val();
      if (startVal && endVal && endVal <= startVal) {
        showToast(__('有效结束时间必须晚于有效开始时间。', 'wp-ai-publish'), 'error');
        return false;
      }
    });
  }

  function initInsertFeaturedImageToggle() {
    var $cb = $('input[name*="[insert_featured_image]"]');
    var $wrap = $('#featured_image_position_wrap');
    $cb.on('change', function () {
      $wrap.toggleClass('hidden', !this.checked);
    });
  }

  function initPromptControls() {
    $('.wp-ai-delete-tpl').on('click', function () {
      var id = $(this).data('id');
      confirmDialog(__('确定要删除此模板吗？此操作不可撤销。', 'wp-ai-publish'), function () {
        ajax('wp_ai_delete_prompt_template', { template_id: id }, function () {
          window.location.href = window.location.href;
        }, function () {
          showToast(__('删除失败', 'wp-ai-publish'), 'error');
        });
      }, __('删除指令模板', 'wp-ai-publish'));
    });

    $('#wp_ai_geo_reset_rules').on('click', function () {
      confirmDialog(__('确定要恢复默认写作规则吗？当前修改将丢失。', 'wp-ai-publish'), function () {
        var defaults = (typeof wp_ai_geo_defaults !== 'undefined' && wp_ai_geo_defaults) ? wp_ai_geo_defaults : {};
        $('#tpl_geo_writing_rules').val(defaults.rules || '');
        showToast(__('已恢复默认写作规则，请保存模板。', 'wp-ai-publish'), 'info');
      }, __('恢复默认写作规则', 'wp-ai-publish'));
    });

    $('#wp_ai_geo_reset_inspection').on('click', function () {
      confirmDialog(__('确定要恢复默认检测规则吗？当前修改将丢失。', 'wp-ai-publish'), function () {
        var defaults = (typeof wp_ai_geo_defaults !== 'undefined' && wp_ai_geo_defaults) ? wp_ai_geo_defaults : {};
        $('#tpl_geo_inspection_rules').val(defaults.inspection || '');
        showToast(__('已恢复默认检测规则，请保存模板。', 'wp-ai-publish'), 'info');
      }, __('恢复默认检测规则', 'wp-ai-publish'));
    });
  }

  function initImportDefaultsButton() {
    if (typeof wp_ai_tpl_defaults === 'undefined') return;
    $('#wp_ai_import_tpl_defaults').on('click', function () {
      var d = wp_ai_tpl_defaults;
      // 基本字段
      $('#tpl_name').val(d.name || '');
      $('#tpl_site_intro').val(d.site_intro || '');
      $('#tpl_content_purpose').val(d.content_purpose || '');
      $('#tpl_site_context').val(d.site_context || '');
      $('#tpl_title_req').val(d.title_requirements || '');
      $('#tpl_summary_req').val(d.summary_requirements || '');
      // GEO 字段
      if (d.geo_company_info)     $('#tpl_geo_company_info').val(d.geo_company_info);
      if (d.geo_writing_rules)    $('#tpl_geo_writing_rules').val(d.geo_writing_rules);
      if (d.geo_extra_default)    $('#tpl_geo_extra_default').val(d.geo_extra_default);
      if (d.geo_inspection_rules) $('#tpl_geo_inspection_rules').val(d.geo_inspection_rules);
    });
  }

  window.wpAiAdminUi = {
    toast: showToast,
    confirm: confirmDialog
  };

  initTabs();
  initGenerateControls();
  initPublishControls();
  initTableActions();
  initCategoryControls();
  initMediaPicker();
  initLogControls();
  initTablePaginationAndBulk();
  initDailyTimeControls();
  initTaskActions();
  initScheduleTimeRange();
  initInsertFeaturedImageToggle();
  initImportDefaultsButton();
  initPromptControls();

  $('#wp-ai-task-paused').on('change', function () {
    $('#wp-ai-task-paused-hidden').val(this.checked ? '1' : '');
  });

  if ($('.wp-ai-log-page').length) {
    refreshLog();
    startLogPolling();
  } else if ($('#wp_ai_generated_table').length || $('#wp_ai_results_container').length) {
    initResultsTable();
    refreshEntries();
  }

  $(window).on('resize', function () {
    applyResponsiveColumns();
  });
});

