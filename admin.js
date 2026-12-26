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

  function setProgress($bar, done, total) {
    var percent = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
    $bar.css('width', percent + '%');
    return percent;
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

  function buildCategorySelect(row) {
    var html = '<select class="wp-ai-category" data-id="' + row.id + '">';
    html += '<option value="" data-id="0">' + esc(__('(未分配)', 'wp-ai-publish')) + '</option>';
    (wp_ai.categories || []).forEach(function (c) {
      var byId = Number(row.category_id || 0) === Number(c.id);
      var byName = row.category_name === c.name;
      var sel = (byId || byName) ? ' selected' : '';
      html += '<option value="' + esc(c.name) + '" data-id="' + c.id + '"' + sel + '>' + esc(c.name) + '</option>';
    });
    html += '</select>';
    return html;
  }

  function refreshEntries() {
    var perPage = $('#wp_ai_per_page').length ? parseInt($('#wp_ai_per_page').val(), 10) : 20;
    var filterCategory = $('#wp_ai_filter_category').length ? $('#wp_ai_filter_category').val() : '';
    var filterStatus = $('#wp_ai_filter_status').length ? $('#wp_ai_filter_status').val() : '';

    var activeTaskId = $('#wp_ai_active_task_id').val() || '';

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
        rows = res.entries;
        total = res.total || 0;
        totalPages = res.total_pages || 1;
        currentPage = res.page || 1;
      } else {
        rows = res || [];
        total = rows.length;
        totalPages = 1;
      }

      var $tbody = $('#wp_ai_generated_table tbody');
      $tbody.empty();

      rows.forEach(function (row) {
        var status = row.published == 1 ? __('已发布', 'wp-ai-publish') : __('未发布', 'wp-ai-publish');
        var link = row.post_url ? '<a href="' + esc(row.post_url) + '" target="_blank">' + esc(__('查看', 'wp-ai-publish')) + '</a>' : '';

        var timeTitle = row.created_at || '-';
        var timeArticle = row.article_generated_at || '-';
        var timePublish = row.published_time || '-';

        var tr = '<tr>';
        tr += '<th scope="row" class="check-column"><input type="checkbox" class="wp-ai-select-entry" value="' + row.id + '" /></th>';
        tr += '<td><input type="text" class="wp-ai-title" data-id="' + row.id + '" value="' + esc(row.title) + '" /></td>';
        tr += '<td><textarea class="wp-ai-summary" data-id="' + row.id + '">' + esc(row.summary) + '</textarea></td>';
        tr += '<td>' + buildCategorySelect(row) + '</td>';
        tr += '<td>' + status + (link ? ('<br>' + link) : '') + '</td>';
        tr += '<td>' + esc(timeTitle) + '</td>';
        tr += '<td>' + esc(timeArticle) + '</td>';
        tr += '<td>' + esc(timePublish) + '</td>';
        tr += '<td><button class="button wp-ai-save-entry" data-id="' + row.id + '">' + esc(__('保存', 'wp-ai-publish')) + '</button> <button class="button wp-ai-delete-entry" data-id="' + row.id + '">' + esc(__('删除', 'wp-ai-publish')) + '</button></td>';
        tr += '</tr>';

        $tbody.append(tr);
      });

      $('#wp_ai_total_items').text(total + ' ' + __('个项目', 'wp-ai-publish'));
      $('#wp_ai_total_pages').text(totalPages);
      $('#wp_ai_current_page').val(currentPage);

      $('#wp_ai_prev_page, .wp-ai-page-btn[data-page="1"]').prop('disabled', currentPage <= 1);
      $('#wp_ai_next_page, #wp_ai_last_page').prop('disabled', currentPage >= totalPages);

      $('#wp_ai_last_page').data('page', totalPages);
      $('#wp_ai_select_all').prop('checked', false);

      $('.wp-ai-sort-col').removeClass('sorted desc asc').addClass('sortable desc');
      var $activeSort = $('.wp-ai-sort-col[data-sort="' + currentOrderBy + '"]');
      if ($activeSort.length) {
        $activeSort.removeClass('sortable desc').addClass('sorted ' + currentOrder.toLowerCase());
      }
    });
  }

  function pollGenerateStatus() {
    var activeTaskId = $('#wp_ai_active_task_id').val() || '';
    ajax('wp_ai_get_generate_status', { task_id: activeTaskId }, function (status) {
      var percent = setProgress($('#wp_ai_generate_progress'), Number(status.done || 0), Number(status.total || 0));
      var txt = status.message || __('空闲', 'wp-ai-publish');

      if (Number(status.total || 0) > 0) {
        txt += ' (' + Number(status.done || 0) + '/' + Number(status.total || 0) + ', ' + percent + '%)';
      }

      $('#wp_ai_generate_status').text(txt);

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
      var percent = setProgress($('#wp_ai_publish_progress'), Number(status.done || 0), Number(status.total || 0));
      var txt = status.message || __('空闲', 'wp-ai-publish');

      if (Number(status.total || 0) > 0) {
        txt += ' (' + Number(status.done || 0) + '/' + Number(status.total || 0) + ', ' + percent + '%)';
      }

      $('#wp_ai_publish_status').text(txt);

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

  function refreshLog() {
    // 从 URL 读取过滤参数
    var filters = {};
    var params = new URLSearchParams(window.location.search);
    ['show_geo','show_cron','show_config','show_admin','show_core','show_other'].forEach(function(k) {
      var v = params.get(k);
      if (v !== null) filters[k] = parseInt(v, 10) ? 1 : 0;
    });
    var data = Object.keys(filters).length ? { filters: filters } : {};
    ajax('wp_ai_get_log', data, function (logs) {
      $('#wp_ai_log').val((logs || []).join('\n'));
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
        alert(__('数量必须大于 0', 'wp-ai-publish'));
        return;
      }

      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      if (!activeTaskId) {
        alert(__('请先选择一个任务', 'wp-ai-publish'));
        return;
      }

      $btn.prop('disabled', true).addClass('updating-message');
      $('#wp_ai_generate_status').text(__('生成已开始...', 'wp-ai-publish'));
      setProgress($('#wp_ai_generate_progress'), 0, 1);
      startGeneratePolling();

      ajax('wp_ai_generate', {
        generation_count: count,
        task_id: activeTaskId,
        prompt_template_id: $('#wp_ai_prompt_template_id').length ? $('#wp_ai_prompt_template_id').val() : 'default'
      }, function (data) {
        $btn.prop('disabled', false).removeClass('updating-message');
        var msg = data.stopped ? __('生成已停止', 'wp-ai-publish') : (__('生成已完成，已保存', 'wp-ai-publish') + Number(data.saved || 0) + __('条', 'wp-ai-publish'));
        $('#wp_ai_task_status_msg').text(msg);
        pollGenerateStatus();
      }, function (err) {
        $btn.prop('disabled', false).removeClass('updating-message');
        var msg = __('生成失败', 'wp-ai-publish');
        if (err && err.data && err.data.message) {
          msg += ' ' + err.data.message;
        } else if (err && err.responseText) {
          msg += ' ' + err.responseText;
        }
        $('#wp_ai_generate_status').text(msg);
        stopGeneratePolling();
        console.error('wp_ai_generate error', err);
      });
    });

    $('#wp_ai_generate_stop').on('click', function () {
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      ajax('wp_ai_stop_generate', { task_id: activeTaskId }, function () {
        $('#wp_ai_generate_status').text(__('正在停止生成...', 'wp-ai-publish'));
      });
    });
  }

  function initPublishControls() {
    $('#wp_ai_publish_start').on('click', function () {
      var $btn = $(this);
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      if (!activeTaskId) {
        alert(__('请先选择一个任务', 'wp-ai-publish'));
        return;
      }

      $btn.prop('disabled', true).addClass('updating-message');
      $('#wp_ai_task_status_msg').text(__('正在发布...', 'wp-ai-publish'));
      setProgress($('#wp_ai_main_progress'), 0, 1);
      $('.wp-ai-progress-wrap').show();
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
    $('#wp_ai_generated_table').on('click', '.wp-ai-save-entry', function () {
      var $tr = $(this).closest('tr');
      var activeTaskId = $('#wp_ai_active_task_id').val() || '';
      var entry = {
        id: Number($(this).data('id') || 0),
        title: $tr.find('.wp-ai-title').val(),
        summary: $tr.find('.wp-ai-summary').val(),
        category_name: $tr.find('.wp-ai-category').val(),
        category_id: Number($tr.find('.wp-ai-category option:selected').data('id') || 0),
        task_id: activeTaskId
      };

      ajax('wp_ai_save_entry', { entry: entry, task_id: activeTaskId }, function () {
        refreshEntries();
      }, function (err) {
        var msg = __('保存失败', 'wp-ai-publish');
        if (err && err.message) msg += ': ' + err.message;
        alert(msg);
      });
    });

    $('#wp_ai_generated_table').on('click', '.wp-ai-delete-entry', function () {
      if (!window.confirm(__('确定删除该条目吗？', 'wp-ai-publish'))) {
        return;
      }

      ajax('wp_ai_delete_entry', { id: Number($(this).data('id') || 0) }, function () {
        refreshEntries();
      }, function () {
        alert(__('删除失败', 'wp-ai-publish'));
      });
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
        '<td><textarea name="' + prefix + '[' + esc(name) + '][keywords]" class="large-text" rows="5" style="min-width: 420px; resize: vertical;">' + esc(name) + '</textarea><p class="description">' + esc(__('支持输入更长内容，可使用逗号或换行分隔多个关键词。', 'wp-ai-publish')) + '</p></td>' +
        '<td><button type="button" class="button wp-ai-remove-cat">' + esc(__('删除', 'wp-ai-publish')) + '</button></td>' +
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
          html += '<img src="' + esc(thumb) + '" style="max-width:160px;" />';
          html += '<button type="button" class="button-secondary wp-ai-remove-featured-image" data-id="' + a.id + '">脳</button>';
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
      if (window.confirm(__('确定要清除所有运行日志吗？', 'wp-ai-publish'))) {
        ajax('wp_ai_clear_log', {}, function () {
          $('#wp_ai_log').val('');
        }, function () {
          alert(__('清除日志失败', 'wp-ai-publish'));
        });
      }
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

    $('.wp-ai-page-btn[data-page="1"]').on('click', function () {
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

    $('.wp-ai-sort-col a').on('click', function (e) {
      e.preventDefault();
      var $th = $(this).closest('th');
      var sortKey = $th.data('sort');

      if (currentOrderBy === sortKey) {
        currentOrder = currentOrder === 'DESC' ? 'ASC' : 'DESC';
      } else {
        currentOrderBy = sortKey;
        currentOrder = 'DESC'; // Default to DESC when switching columns
      }

      currentPage = 1;
      refreshEntries();
    });

    $('#wp_ai_select_all').on('change', function () {
      $('.wp-ai-select-entry').prop('checked', $(this).prop('checked'));
    });

    $('#wp_ai_generated_table').on('change', '.wp-ai-select-entry', function () {
      var total = $('.wp-ai-select-entry').length;
      var checked = $('.wp-ai-select-entry:checked').length;
      $('#wp_ai_select_all').prop('checked', total > 0 && total === checked);
    });

    $('#wp_ai_do_bulk_action').on('click', function () {
      var action = $('#wp_ai_bulk_action').val();
      if (action === 'delete') {
        var ids = [];
        $('.wp-ai-select-entry:checked').each(function () {
          ids.push($(this).val());
        });

        if (ids.length === 0) {
          alert(__('请选择要删除的项', 'wp-ai-publish'));
          return;
        }

        if (window.confirm(__('确定要批量删除这 ' + ids.length + ' 个条目吗？', 'wp-ai-publish'))) {
          ajax('wp_ai_bulk_delete_entries', { ids: ids }, function () {
            refreshEntries();
          }, function () {
            alert(__('批量删除失败', 'wp-ai-publish'));
          });
        }
      } else {
        alert(__('请选择批量操作项', 'wp-ai-publish'));
      }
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
      if (!window.confirm(__('确定删除该任务吗？其生成的结果也将失去关联。', 'wp-ai-publish'))) return;

      var $btn = $(this);
      ajax('wp_ai_delete_task', { task_id: id }, function () {
        $btn.closest('tr').fadeOut();
      });
    });

    $('.wp-ai-schedule-toggle').on('change', function () {
      var val = $(this).val();
      $('.schedule-field').hide();
      if (val === 'daily') {
        $('.daily-field').show();
      } else {
        $('.weekly-field, .monthly-field').show();
        if (val === 'weekly') {
          $('.monthly-field').not('.weekly-field').hide();
        } else {
          $('.weekly-field').not('.monthly-field').hide();
        }
      }
      // Unified handling for week/month specific fields if any overlap
      $('.schedule-field.' + val + '-field').show();
      if (val !== 'daily') $('.schedule-field.weekly-field.monthly-field').show();
    });

    $('#wp_ai_active_task_id').on('change', function () {
      var val = $(this).val();
      if (val) {
        $('#wp_ai_task_controls, #wp_ai_results_container').show();
        refreshEntries();
      } else {
        $('#wp_ai_task_controls, #wp_ai_results_container').hide();
      }
    });

    $(document).on('click', '.wp-ai-toggle-pause-task', function () {
      var id = $(this).data('id');
      ajax('wp_ai_toggle_task_pause', { task_id: id }, function () {
        window.location.href = window.location.href;
      }, function (err) {
        var msg = __('操作失败', 'wp-ai-publish');
        if (err && err.message) msg += ': ' + err.message;
        alert(msg);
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
        alert(__('有效结束时间必须晚于有效开始时间。', 'wp-ai-publish'));
        return false;
      }
    });
  }

  function initInsertFeaturedImageToggle() {
    var $cb = $('input[name*="[insert_featured_image]"]');
    var $wrap = $('#featured_image_position_wrap');
    $cb.on('change', function () {
      $wrap.toggle(this.checked);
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

  $('#wp-ai-task-paused').on('change', function () {
    $('#wp-ai-task-paused-hidden').val(this.checked ? '1' : '');
  });

  if ($('.wp-ai-log-page').length) {
    refreshLog();
    startLogPolling();
  } else if ($('#wp_ai_generated_table').length || $('#wp_ai_results_container').length) {
    refreshEntries();
    // pollGenerateStatus(); // Only start if active?
    // pollPublishStatus();
  }
});

