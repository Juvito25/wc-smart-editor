;(function ($) {
  'use strict';

  var changes    = {};  // { "id_field": { id, field, value } }
  var cancelBulk = false;

  // ── Utilidades ────────────────────────────────────────────────────────

  function changeCount() { return Object.keys(changes).length; }

  function updateSaveBtn() {
    var n = changeCount();
    $('#wse2_save_all, #wse2_save_all_bottom').prop('disabled', n === 0);
    $('#wse2_change_count, .wse2_change_count_ref').text(n);
  }

  function registerChange(id, field, value) {
    var key = id + '_' + field;
    changes[key] = { id: id, field: field, value: value };
    updateSaveBtn();
  }

  function markRowDirty(id) {
    $('.wse2-row[data-id="' + id + '"]').addClass('wse2-dirty');
  }

  function toast(msg, type) {
    var cls = type === 'error' ? 'wse2-toast-error' : (type === 'success' ? 'wse2-toast-success' : 'wse2-toast-info');
    var $t = $('<div class="wse2-toast ' + cls + '">' + msg + '</div>');
    $('body').append($t);
    setTimeout(function () { $t.addClass('wse2-toast-show'); }, 10);
    setTimeout(function () { $t.removeClass('wse2-toast-show'); setTimeout(function(){ $t.remove(); }, 400); }, 3500);
  }

  // ── Edición inline ────────────────────────────────────────────────────

  $(document).on('click', '.wse2-cell-editable', function () {
    if ($(this).hasClass('wse2-editing')) return;
    var $cell  = $(this);
    var field  = $cell.data('field');
    var id     = $cell.data('id');
    var isArea = $cell.hasClass('wse2-textarea') || $cell.hasClass('wse2-short-cell');
    var val    = $cell.text().trim();
    if (val === '—') val = '';

    $cell.addClass('wse2-editing');

    var $input;
    if (isArea) {
      $input = $('<textarea class="wse2-inline-input wse2-inline-textarea">').val(val);
    } else {
      var inputType = ($cell.hasClass('wse2-price-cell') || $cell.hasClass('wse2-stock-cell')) ? 'number' : 'text';
      $input = $('<input type="' + inputType + '" class="wse2-inline-input">').val(val);
      if (inputType === 'number') $input.attr({ min: 0, step: field === 'stock_quantity' ? 1 : '0.01' });
    }

    $cell.empty().append($input);
    $input.focus().select();

    function commit() {
      var newVal = $input.val().trim();
      $cell.removeClass('wse2-editing').empty().text(newVal || '—');
      registerChange(id, field, newVal);
      markRowDirty(id);
    }

    $input.on('blur', commit);
    $input.on('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); commit(); }
      if (e.key === 'Escape') {
        $cell.removeClass('wse2-editing').empty().text(val || '—');
      }
    });
  });

  // Status select
  $(document).on('change', '.wse2-status-select', function () {
    var $sel = $(this);
    registerChange($sel.data('id'), 'status', $sel.val());
    markRowDirty($sel.data('id'));
  });

  // Toggle descripción completa
  $(document).on('click', '.wse2-desc-toggle', function () {
    var id   = $(this).data('id');
    var $div = $('#desc_' + id);
    var vis  = $div.is(':visible');
    $div.toggle(!vis);
    $(this).text(vis ? '▶ Descripción completa' : '▼ Ocultar descripción');
  });

  // ── Guardar todo ──────────────────────────────────────────────────────

  function saveAll() {
    if (changeCount() === 0) return;
    var $btn = $('#wse2_save_all, #wse2_save_all_bottom');
    $btn.prop('disabled', true).text('Guardando...');

    var changeList = Object.values(changes);

    $.post(wse2.ajaxUrl, {
      action:  'wse2_save_products',
      nonce:   wse2.nonce,
      changes: JSON.stringify(changeList),
    }, function (res) {
      if (res.success) {
        toast('✅ ' + res.data.message, 'success');
        changes = {};
        updateSaveBtn();
        $('.wse2-dirty').removeClass('wse2-dirty');
      } else {
        toast('❌ ' + (res.data || 'Error al guardar.'), 'error');
      }
      $btn.text('💾 Guardar todos los cambios (0)');
    }).fail(function () {
      toast('❌ Error de conexión.', 'error');
      $btn.prop('disabled', false).text('💾 Guardar todos los cambios (' + changeCount() + ')');
    });
  }

  $(document).on('click', '#wse2_save_all, #wse2_save_all_bottom', saveAll);

  // ── Selección masiva ──────────────────────────────────────────────────

  $('#wse2_check_all').on('change', function () {
    $('.wse2-row-check').prop('checked', $(this).is(':checked'));
  });

  function getSelectedIds() {
    var ids = [];
    $('.wse2-row-check:checked').each(function () { ids.push($(this).val()); });
    return ids;
  }

  // ── Acciones masivas de precio ────────────────────────────────────────

  var currentBulkAction = '';

  var bulkConfig = {
    bulk_price_increase: {
      title: '📈 Aumentar precios',
      label: 'Porcentaje de aumento (%)',
      desc:  'El precio regular de todos los productos seleccionados se aumentará en este porcentaje.',
    },
    bulk_price_decrease: {
      title: '📉 Reducir precios',
      label: 'Porcentaje de reducción (%)',
      desc:  'El precio regular se reducirá en este porcentaje.',
    },
    bulk_sale_discount: {
      title: '🏷️ Aplicar precio de oferta',
      label: 'Porcentaje de descuento (%)',
      desc:  'Se generará un precio de oferta con este descuento sobre el precio regular.',
    },
    bulk_clear_sale: {
      title: '✖️ Quitar ofertas',
      label: '',
      desc:  'Se eliminará el precio de oferta de todos los productos seleccionados.',
    },
  };

  $(document).on('click', '.wse2-bulk-btn:not(.wse2-ai-btn)', function () {
    var action = $(this).data('action');
    if (action === 'bulk_clear_sale') {
      executeBulkPrice(action, 0);
      return;
    }
    currentBulkAction = action;
    var cfg = bulkConfig[action] || {};
    $('#wse2_modal_title').text(cfg.title || 'Acción masiva');
    $('#wse2_modal_label').text(cfg.label || 'Valor:');
    $('#wse2_modal_desc').text(cfg.desc  || '');
    $('#wse2_modal_input').val(10).show();
    if (!cfg.label) $('#wse2_modal_input').hide();
    $('#wse2_bulk_modal').show();
  });

  $('#wse2_modal_cancel').on('click', function () { $('#wse2_bulk_modal').hide(); });
  $('#wse2_modal_confirm').on('click', function () {
    var val = parseFloat($('#wse2_modal_input').val());
    $('#wse2_bulk_modal').hide();
    executeBulkPrice(currentBulkAction, val);
  });

  function executeBulkPrice(action, value) {
    var ids = getSelectedIds();
    if (ids.length === 0) {
      // Si no hay seleccionados, usar todos los de la tabla
      $('.wse2-row').each(function () { ids.push($(this).data('id')); });
    }
    if (ids.length === 0) { toast('No hay productos.', 'error'); return; }

    $.post(wse2.ajaxUrl, {
      action:      'wse2_bulk_price',
      nonce:       wse2.nonce,
      bulk_action: action,
      value:       value,
      product_ids: JSON.stringify(ids),
    }, function (res) {
      if (res.success) {
        toast('✅ ' + res.data.message, 'success');
        // Actualizar celdas en la tabla
        $.each(res.data.new_prices || {}, function (pid, info) {
          var $row = $('.wse2-row[data-id="' + pid + '"]');
          $row.find('[data-field="' + info.field + '"]').text(info.value || '—');
        });
      } else {
        toast('❌ ' + (res.data || 'Error.'), 'error');
      }
    });
  }

  // ── Generación IA individual ──────────────────────────────────────────

  $(document).on('click', '.wse2-ai-single', function () {
    var $btn = $(this);
    var id   = $btn.data('id');
    var type = $btn.data('type');

    $btn.addClass('wse2-ai-loading').prop('disabled', true);

    $.post(wse2.ajaxUrl, {
      action:     'wse2_generate_ai',
      nonce:      wse2.nonce,
      product_id: id,
      type:       type,
    }, function (res) {
      $btn.removeClass('wse2-ai-loading').prop('disabled', false);
      if (!res.success) { toast('❌ ' + (res.data || 'Error IA.'), 'error'); return; }

      var data = res.data.data;
      var $row = $('.wse2-row[data-id="' + id + '"]');

      applyAiData(id, $row, data);
      toast('✅ Contenido generado para #' + id, 'success');
    }).fail(function () {
      $btn.removeClass('wse2-ai-loading').prop('disabled', false);
      toast('❌ Error de conexión con IA.', 'error');
    });
  });

  function applyAiData(id, $row, data) {
    if (data.title) {
      $row.find('[data-field="name"]').text(data.title);
      registerChange(id, 'name', data.title);
    }
    if (data.description) {
      $row.find('[data-field="description"]').text(data.description);
      registerChange(id, 'description', data.description);
    }
    if (data.short_description) {
      $row.find('[data-field="short_description"]').text(data.short_description);
      registerChange(id, 'short_description', data.short_description);
    }
    if (data.tags && data.tags.length) {
      registerChange(id, 'tags', data.tags);
    }
    markRowDirty(id);
  }

  // ── Generación IA masiva ──────────────────────────────────────────────

  $(document).on('click', '[data-action="ai_all_descriptions"]', function () {
    var ids = [];
    $('.wse2-row').each(function () { ids.push($(this).data('id')); });
    if (!ids.length) return;

    cancelBulk = false;
    $('#wse2_ai_modal').show();
    $('#wse2_ai_modal_title').text('Generando con IA...');
    $('#wse2_progress_bar').css('width', '0%');

    runAiBulk(ids, 0);
  });

  function runAiBulk(ids, index) {
    if (cancelBulk || index >= ids.length) {
      $('#wse2_ai_modal').hide();
      if (!cancelBulk) toast('✅ IA completada para ' + ids.length + ' productos.', 'success');
      return;
    }

    var id      = ids[index];
    var pct     = Math.round(((index) / ids.length) * 100);
    var $row    = $('.wse2-row[data-id="' + id + '"]');
    var name    = $row.data('name') || '#' + id;

    $('#wse2_progress_bar').css('width', pct + '%');
    $('#wse2_ai_modal_status').text('(' + (index+1) + '/' + ids.length + ') Procesando: ' + name);

    $.post(wse2.ajaxUrl, {
      action:     'wse2_generate_ai',
      nonce:      wse2.nonce,
      product_id: id,
      type:       'all',
    }, function (res) {
      if (res.success) applyAiData(id, $row, res.data.data);
      setTimeout(function () { runAiBulk(ids, index + 1); }, 300);
    }).fail(function () {
      setTimeout(function () { runAiBulk(ids, index + 1); }, 500);
    });
  }

  $('#wse2_ai_cancel').on('click', function () {
    cancelBulk = true;
    $('#wse2_ai_modal').hide();
    toast('Proceso cancelado.', 'info');
  });

  // ── Seleccionar todo ──────────────────────────────────────────────────

  $('#wse2_check_all').on('change', function () {
    $('.wse2-row-check').prop('checked', $(this).is(':checked'));
  });

}(jQuery));
