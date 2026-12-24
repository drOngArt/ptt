(function ($) {
  'use strict';

  var danceResults = {};
  var reloadPending = false;
  var refreshDelay = Math.max(1000, parseInt(window.adminRefreshTimer, 10) || 5000);

  function isTrue(value) {
    return value === true || value === 1 || value === '1' || value === 'true';
  }

  function showPollingError(message) {
    $('#roundPollingStatus').text(message || '').prop('hidden', !message);
  }

  function modalIsOpen() {
    return $('.modal.show, .modal.in').length > 0;
  }

  function reloadWhenPossible() {
    if (!reloadPending) return false;
    if (!modalIsOpen()) {
      if (Number(roundIdFromDB) === 0) window.location.replace(baseURI + '/admin/round');
      else window.location.reload();
    }
    return true;
  }

  function scheduleCheck() {
    window.setTimeout(checkResults, refreshDelay);
  }

  function updateJudgeStatus($row, judge) {
    var $battery = $row.find('.matrix-battery').empty();
    if (isTrue(judge.status)) {
      var level = Number(judge.batteryLevel);
      var icon = 'fa-battery-full';
      if (level < 20) icon = 'fa-battery-empty';
      else if (level < 40) icon = 'fa-battery-quarter';
      else if (level < 60) icon = 'fa-battery-half';
      else if (level < 80) icon = 'fa-battery-three-quarters';

      $('<i>').addClass('fa fa-rotate-270 ' + icon)
        .attr('title', isFinite(level) ? level + '%' : 'Połączony')
        .appendTo($battery);
    }

    var name = [judge.lastName, judge.firstName].filter(Boolean).join(' ');
    $row.find('.matrix-judge-name').text(name);
    $row.find('.matrix-password')
      .attr('href', baseURI + '/admin/password/' + encodeURIComponent(judge.id || '') + '/false')
      .prop('hidden', !isTrue(judge.without_pass) || !judge.id);
  }

  function renderMatrix(result) {
    var $table = $('#roundJudgeMatrix');
    danceResults = Object.create(null);

    (result.danceResults || []).forEach(function (dance) {
      var bySign = Object.create(null);
      (dance.judges || []).forEach(function (judge) {
        bySign[String(judge.sign)] = judge;
      });

      danceResults[String(dance.id)] = {
        panelKey: dance.panelKey,
        judges: bySign
      };
      $table.find('th.matrix-dance-heading[data-dance-id="' + dance.id + '"]')
        .toggleClass('matrix-closed', isTrue(dance.closed));
    });

    var statuses = Object.create(null);
    (result.matrixJudges || []).forEach(function (row) {
      statuses[row.key] = row.judge;
    });

    $table.find('tbody tr[data-judge-key]').each(function () {
      var $row = $(this);
      var sign = $row.attr('data-judge-sign');
      var rowKey = $row.attr('data-judge-key');

      if (statuses[rowKey]) updateJudgeStatus($row, statuses[rowKey]);
      else $row.find('.matrix-battery').empty();

      $row.find('.matrix-vote').each(function () {
        var $button = $(this);
        var danceId = $button.attr('data-dance-id');
        var dance = $button.attr('data-dance-name');
        // Jeden wiersz może oceniać dla dwóch paneli: panel należy do pola,
        // nie do całego wiersza.
        var panelKey = $button.attr('data-panel-key');
        var column = danceResults[danceId];
        var judge = column && column.panelKey === panelKey && column.judges[sign];
        var completed = !!judge && isTrue(judge.completed);
        var state = !judge ? 'unknown' : completed ? 'completed' : 'pending';
        var label = !judge ? 'Brak danych' : completed ? 'Typowania odebrane' : 'Oczekuje na typowania';
        var icon = !judge ? 'fa-minus' : completed ? 'fa-check-square-o' : 'fa-hourglass-start';

        $button.removeClass('matrix-unknown matrix-pending matrix-completed')
          .addClass('matrix-' + state)
          .prop('disabled', !completed)
          .attr('title', label)
          .attr('aria-label', $button.attr('data-dance-description') + ', ' + dance + ', sędzia ' + sign + ': ' + label);
        $button.find('i').attr('class', 'fa ' + icon);
      });
    });
  }

  function checkResults() {
    if (reloadWhenPossible()) {
      if (modalIsOpen()) scheduleCheck();
      return;
    }

    $.ajax({
      url: baseURI + '/admin/round/roundResults/' + roundIdFromDB,
      type: 'GET',
      dataType: 'json',
      cache: false,
      timeout: 10000,
      data: {
        viewRoundId: localRoundId || 0,
        viewMatrixSignature: window.roundMatrixSignature || ''
      }
    }).done(function (result) {
      if (isTrue(result.error)) {
        showPollingError('Nie udało się odczytać typowań. Ponawiam połączenie…');
        return;
      }

      if (Number(roundIdFromDB) === 0 &&
          (isTrue(result.newRound) ||
           (Object.prototype.hasOwnProperty.call(result, 'localRoundId') &&
            Number(result.localRoundId || 0) !== Number(localRoundId || 0)))) {
        reloadPending = true;
        reloadWhenPossible();
        return;
      }

      if (!Array.isArray(result.danceResults) || !Array.isArray(result.matrixJudges)) {
        showPollingError('Brak danych paneli. Sprawdź aktualizację kontrolera.');
        return;
      }

      // HTML i numer panelu muszą odpowiadać tej samej obsadzie.
      if ((result.matrixSignature || '') !== (window.roundMatrixSignature || '')) {
        reloadPending = true;
        reloadWhenPossible();
        return;
      }

      renderMatrix(result);
      showPollingError(result.message || '');
    }).fail(function (xhr, status, error) {
      showPollingError('Brak aktualnych danych sędziów. Ponawiam połączenie…');
      console.error('Odczyt typowań:', status, xhr.status, error);
    }).always(function () {
      if (!reloadPending || modalIsOpen()) scheduleCheck();
    });
  }

  function renderVotes(votes) {
    var $container = $('<div>');
    votes = votes || {};
    var numbers = Object.keys(votes);

    if (!numbers.length) {
      return $container.text('Brak zapisanych typowań.');
    }

    // Zachowanie dotychczasowego układu: od 5 do 8 numerów w wierszu.
    var bestInRow = 8;
    for (var n = 8; n > 4; n--) {
      if (numbers.length % n === 0) {
        bestInRow = n;
        break;
      }
      if (numbers.length % n > numbers.length % bestInRow) bestInRow = n;
    }

    for (var i = 0; i < numbers.length; i += bestInRow) {
      var $table = $('<table>').addClass('table table-striped table-bordered');
      var $body = $('<tbody>').appendTo($table);
      var $numbers = $('<tr>').appendTo($body);
      var $notes = $('<tr>').appendTo($body);

      numbers.slice(i, i + bestInRow).forEach(function (number) {
        var vote = votes[number] || {};
        var note = vote.note == null ? '' : String(vote.note);
        if (isTrue(vote.rmark)) note += ' (R)';

        $('<td>').append($('<div>').addClass('votes-numbers').text(number)).appendTo($numbers);
        $('<td>').append($('<div>').addClass('votes-notes').text(note)).appendTo($notes);
      });

      $container.append($table);
    }

    return $container;
  }

  function confirmationText(value) {
    return $('<div>').text(value || '').html();
  }

  $(function () {
    checkResults();

    $(document).on('click', '.judgeResultsButton', function () {
      var $button = $(this);
      var sign = $button.attr('data-judge-sign');
      var id = $button.attr('data-dance-id');
      var dance = $button.attr('data-dance-name');
      var panelKey = $button.attr('data-panel-key');
      var panelLabel = $button.attr('data-panel-label');
      var column = danceResults[id];
      var judge = column && column.panelKey === panelKey && column.judges[sign];

      if (!judge || !isTrue(judge.completed)) return;

      var name = [judge.lastName, judge.firstName].filter(Boolean).join(' ');
      if (!name) name = $button.attr('data-judge-name');

      $('#judgeResultsSign').text((panelLabel ? 'Panel ' + panelLabel + ' | ' : '') + 'Sędzia ' + sign + ' | ' + name);
      $('#judgeResultsRound').text($button.attr('data-dance-description') + ', ' + dance);
      $('#roundToUndoJudge').val(id);
      $('#judgeToUndo').val(sign);
      $('#judgeResultsVotes').empty().append(renderVotes(judge.votes));
      $('#judgeUndoButton').prop('disabled', false);
    });

    $('.judgeResults').on('hidden.bs.modal', function () {
      $('#roundToUndoJudge, #judgeToUndo').val('');
      $('#judgeUndoButton').prop('disabled', true);
      reloadWhenPossible();
    });

    $('.confirmation').on('click', function (e) {
      e.preventDefault();
      var link = $(this).attr('href');
      bootbox.dialog({
        title: 'Zakończyć taniec?',
        message: confirmationText(roundName),
        buttons: {
          cancel: { label: 'Anuluj', className: 'btn btn-warning button-menu' },
          success: {
            label: 'OK',
            className: 'btn btn-primary button-menu',
            callback: function () { window.location.href = link; }
          }
        }
      });
    });

    $('#judgeUndoButton').on('click', function (e) {
      e.preventDefault();
      if (!$('#roundToUndoJudge').val() || !$('#judgeToUndo').val()) return;

      bootbox.dialog({
        title: 'Cofnąć typowania sędziego?',
        message: confirmationText($('#judgeResultsSign').text() + ' – ' + $('#judgeResultsRound').text()),
        buttons: {
          cancel: { label: 'Anuluj', className: 'btn-default' },
          success: {
            label: 'OK',
            className: 'btn-primary',
            callback: function () {
              document.getElementById('judgeUndoForm').submit();
            }
          }
        }
      });
    });
  });
})(jQuery);
