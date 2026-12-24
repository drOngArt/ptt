$(function () {
  const $table = $('#programEditTable');

  let mode = '';
  let lastOrder = 0;
  let mouse = null;
  const rows = () => $table.find('tr.program-round');
  const selectedRows = () => rows().filter('.selected-round');

  function updateSelectionButtons() {
      const $selected = selectedRows();
      const $all = rows();
  
      const hasSelection = $selected.length > 0;
  
      const isGrouped = $selected.toArray().some(row =>
          Boolean($(row).find('.executionGroupInput').val())
      );
  
      const indices = $selected.map(function () {
          return $all.index(this);
      }).get();
  
      const isAdjacent =
          indices.length >= 2 &&
          indices[indices.length - 1] - indices[0] + 1 === indices.length;
  
      $('#splitRounds')
          .prop('hidden', !!mode || !hasSelection || isGrouped)
          .prop('disabled', !!mode || !isAdjacent);
  
      $('#unlinkRounds')
          .prop('hidden', !!mode || !hasSelection || !isGrouped)
          .prop('disabled', !!mode);
  }
  
  function clearSelection() {
      rows().removeClass('selected-round');
      updateSelectionButtons();
  }

  function refresh() {
    rows().removeClass('conflict-round conflict-potential');
    $table.children('tbody.program-item').each(function (i) {
      const $r = $(this).children('tr');

      $r.find('.program-lp').text('');
      $r.first().find('.program-lp').text((i + 1) + '.');

      $(this).toggleClass('grouped', $r.length > 1);

      $r.each(function () {
        const $row = $(this);
        const g = $row.find('.executionGroupInput').val();
        $row.find('.slotInput').prop('hidden', !g);
      });
      if ($table.sortable('instance')) {
        $table.sortable('refresh');
      }
      updateSelectionButtons();
    });
  }

  // =========================================================
  // Ustawienie parkietu A / B / AB
  // =========================================================
  function floor($r, f) {
    $r.find('.floorInput').val(f);
    $r.toggleClass('floor-b', f === 'B');
    $r.find('.floor-button').each(function () {
      $(this).toggleClass(
        'active',
        $(this).data('floor') === f
      );
    });
  }

  // Kliknięcie przycisku parkietu
  $table.on('click', '.floor-button', function () {
      if (mode)
        return;
      const $r = $(this).closest('tr');
      const f = $(this).data('floor');

      floor(
        $r,
        $r.find('.floorInput').val() === f ? 'AB' : f
      );
  });

  // =========================================================
  // Łączenie kategorii - przycisk "Podziel"
  // =========================================================
  $table.on('click', '.round-description', function (e) {

    if (mode) return;

    if ($(e.target).closest('input, button, select, label, a').length) {
        return;
    }

    const $row = $(this).closest('tr.program-round');

    if (Number($row.data('is-dance')) !== 1) return;

    const group = $row.find('.executionGroupInput').val();
    const isSelected = $row.hasClass('selected-round');

    if (group) {

        // Zaznaczenie całego połączonego punktu
        clearSelection();

        if (!isSelected) {
            $row.parent()
                .children('tr.program-round')
                .addClass('selected-round');
        }

    } else {

        // Usunięcie zaznaczenia połączonych kategorii
        selectedRows().each(function () {
            if ($(this).find('.executionGroupInput').val()) {
                $(this).removeClass('selected-round');
            }
        });

        // Dodanie lub usunięcie pojedynczej kategorii
        $row.toggleClass('selected-round');
    }

    updateSelectionButtons();
  });
  
  
  $('#splitRounds').on('click', function () {
  
      if (mode) return;
  
      const $all = rows();
      const $sel = selectedRows();
  
      if ($sel.length < 2) return;
  
      const indices = $sel.map(function () {
          return $all.index(this);
      }).get();
  
      const isAdjacent =
          indices[indices.length - 1] - indices[0] + 1 === indices.length;
  
      const isGrouped = $sel.toArray().some(row =>
          Boolean($(row).find('.executionGroupInput').val())
      );
  
      if (!isAdjacent || isGrouped) {
          alert('Wybierz sąsiadujące, niepołączone rundy.');
          return;
      }
  
      const id = 1 + Math.max(
          0,
          ...$all.find('.executionGroupInput').map(function () {
              return Number(this.value) || 0;
          }).get()
      );
  
      const $target = $sel.first().parent();
  
      $sel.each(function () {
  
          const $row = $(this);
          const $old = $row.parent();
  
          $row.find('.executionGroupInput').val(id);
          $row.find('.slotInput').val(1);
  
          // Domyślnie wspólny parkiet
          floor($row, 'AB');
  
          if (!$old.is($target)) {
  
              $row.appendTo($target);
  
              if (!$old.children().length) {
                  $old.remove();
              }
          }
      });
  
      clearSelection();
      refresh();
  });

  // =========================================================
  // Rozłączanie kategorii
  // =========================================================

  $('#unlinkRounds').on('click', function () {

    if (mode) return;

    $table.children('tbody.grouped').each(function () {

        const $body = $(this);

        if (!$body.find('.selected-round').length) return;

        let $anchor = $body;

        $body.children('tr.program-round').each(function () {

            const $row = $(this);

            $row.find('.executionGroupInput').val('');
            $row.find('.slotInput').val(1);

            floor($row, 'AB');

            const $new = $('<tbody class="program-item">')
                .insertAfter($anchor);

            $row.appendTo($new);

            $anchor = $new;
        });

        $body.remove();
    });

    clearSelection();
    refresh();
  });
  
  // =========================================================
  // Zarządzanie trybami edycji
  //
  // ''      - normalna edycja programu
  // 'names' - edycja nazw alternatywnych
  // 'order' - ręczna kolejność sędziowania
  // =========================================================
  function setMode(next) {
      mode = next;
      clearSelection();
      const busy = !!mode;

      // Blokowanie przeciągania
      $table.sortable(busy ? 'disable' : 'enable');

      // Blokowanie pozostałych elementów konfiguracji
      $(
          '.config-control,' +
          '.danceCheckbox,' +
          '#splitRounds,' +
          '#unlinkRounds,' +
          '#checkConflicts,' +
          '#submitButton1,' +
          '#submitButton2'
      ).prop('disabled', busy);

      // Przycisk zmiany nazw
      $('#altNames')
          .prop('disabled', mode === 'order')
          .toggleClass('btn-success', mode === 'names')
          .toggleClass('btn-warning', mode !== 'names')
          .text(
              mode === 'names'
                  ? 'Zakończ zmiany'
                  : 'Zmień nazwy'
          );

      // Przycisk zmiany kolejności
      $('#startStop')
          .prop('disabled', mode === 'names')
          .toggleClass('btn-success', mode === 'order')
          .toggleClass('btn-warning', mode !== 'order')
          .text(
              mode === 'order'
                  ? 'Zakończ zmiany'
                  : 'Zmień kolejność'
          );
  }


  // =========================================================
  // Edycja nazw alternatywnych
  // =========================================================

  $('#altNames').on('click', function () {
    if (mode === 'names') {
      // Zakończenie edycji
      rows().each(function () {
          const $r = $(this);
          const v = $r.find('.alternativeInput').val();
          $r.find('.alternativeDescription')
              .text(v)
              .prop('hidden', !v);
      });

      $('.alternativeInput').prop('hidden', true);
      setMode('');
    } 
    else {
      // Rozpoczęcie edycji
      setMode('names');
      $('.alternativeInput').prop('hidden', false);
      $('.alternativeDescription').prop('hidden', true);
    }
  });


  // =========================================================
  // Ręczne ustalanie kolejności sędziowania
  // =========================================================

  $('#startStop').on('click', function () {
    if (mode === 'order') {
      setMode('');
      return;
    }
    setMode('order');
    lastOrder = 0;
  });


  // Kliknięcie komórki zawierającej taniec

  $table.on('click', 'tablecell', function () {
    if (mode !== 'order')
      return;

    const $cell = $(this);
    const $input = $cell.find('input[name^="order"]');

    // Pierwsze kliknięcie - wyczyszczenie starej numeracji
    if (lastOrder === 0) {
      $table.find('input[name^="order"]').val('');
      $table.find('tc-order').text('');
    }

    const n = Number($input.val());
    if (n > 0) {
      // Usunięcie numeru po ponownym kliknięciu
      $input.val('');
      $cell.find('tc-order').text('');
      // Korekta pozostałych numerów
      $table.find('input[name^="order"]').each(function () {
        if (Number(this.value) > n) {
          this.value = Number(this.value) - 1;
          $(this).siblings('tc-order').text(this.value);
        }
      });
      lastOrder--;
    } 
    else {// Nadanie kolejnego numeru
      $input.val(++lastOrder);
      $cell.find('tc-order').text(lastOrder);
    }
  });


  // =========================================================
  // Dwuklik opisu - kopiowanie do nazwy alternatywnej
  // =========================================================
  $table.on('dblclick', '.round-description', function (e) {
      if ($(e.target).is('input'))
        return;

      const $r = $(this);
      $r.find('.alternativeInput').val(
        $r.find('.description').text().trim()
      );
      if (mode !== 'names') {
        $r.find('.alternativeDescription')
            .text($r.find('.alternativeInput').val())
            .prop('hidden', false);
      }
  });


  // =========================================================
  // Przeciąganie punktów programu
  // =========================================================
  $table.sortable({
      items: '> tbody.program-item',
      axis: 'y',
      handle: '.program-round',
      distance: 8,
      cancel: 'input,button,label,select,textarea',
      placeholder: 'sortable-placeholder',
      forcePlaceholderSize: true,

      // Rozpoczęcie przeciągania
      start: function (e, ui) {
        clearSelection();

        mouse = { x: e.pageX, y: e.pageY };
        ui.item.addClass('dragging-row');
      },

      // Aktualizacja położenia kursora
      sort: function (e) {
        mouse = {
          x: e.pageX,
          y: e.pageY
        };
      },

      // Zakończenie przeciągania
      stop: function (e, ui) {
        ui.item.removeClass('dragging-row');
        const o = $table.offset();
        const x = e.pageX;
        const y = e.pageY;

        // Usunięcie punktu po przeciągnięciu poza tabelę
        if (
            x < o.left - 12 ||
            x > o.left + $table.outerWidth() + 12 ||
            y < o.top - 12 ||
            y > o.top + $table.outerHeight() + 12
        ) {
            ui.item.remove();
        }
        refresh();
      }
  });

  // =========================================================
  // Sprawdzanie konfliktów w programie
  // =========================================================
  
  $('#checkConflicts').on('click', function () {
  
      if (mode) return;
  
      const $button = $(this);
      const $form = $table.closest('form');
      const $content = $('#programConflictsContent');
  
      const modal = bootstrap.Modal.getOrCreateInstance(
          document.getElementById('programConflictsModal')
      );
  
      rows().removeClass(
          'conflict-round conflict-potential'
      );
  
      $button.prop('disabled', true);
  
      $content.html(`
          <div class="text-center p-4">
              <i class="fa fa-spinner fa-pulse fa-2x"></i>
              <div class="mt-2">
                  Trwa sprawdzanie programu...
              </div>
          </div>
      `);
  
      modal.show();
  
      // Zabezpieczenie tekstów wstawianych do HTML
      const escape = value =>
          $('<div>').text(value ?? '').html();
  
      const highlight = (id, potential) => {
  
          const $row = rows().filter(function () {
              return $(this)
                  .find('input[name="roundId[]"]')
                  .val() === id;
          });
  
          if (potential) {
              if (!$row.hasClass('conflict-round')) {
                  $row.addClass('conflict-potential');
              }
          } else {
              $row.removeClass('conflict-potential')
                  .addClass('conflict-round');
          }
      };
  
      $.ajax({
          url: $button.data('url'),
          method: 'POST',
          data: $form.serialize(),
          dataType: 'json',
          timeout: 30000, // 30 sekund
  
          success: function (response) {
  
              let html = '';
  
              const labels = {
                  simultaneous: 'Jednoczesny występ',
                  consecutive: 'Dwa kolejne punkty programu',
                  slot: 'Różne zestawy tego samego punktu'
              };
  
              if (!response.conflicts.length) {
  
                  const incomplete = response.unavailable.length > 0;
  
                  html += `
                      <div class="alert alert-${incomplete ? 'warning' : 'success'}">
                          <i class="fa fa-check"></i>
                          ${incomplete
                              ? 'Nie wykryto konfliktów w dostępnych danych.'
                              : 'Nie wykryto konfliktów w programie turnieju.'}
                      </div>
                  `;
  
              } else {
  
                  html += `
                      <div class="alert alert-warning">
                          Wykryto konfliktów:
                          <b>${response.count}</b>
                      </div>
                  `;
              }
  
              response.conflicts.forEach(function (conflict) {
  
                  const a = conflict.first;
                  const b = conflict.second;
  
                  const color = conflict.potential
                      ? 'warning'
                      : 'danger';
  
                  highlight(a.rowId, conflict.potential);
                  highlight(b.rowId, conflict.potential);
  
                  html += `
                      <div class="conflict-result border rounded mb-2 p-2">
  
                          <div class="mb-2">
                              <span class="badge bg-${color}">
                                  ${conflict.potential
                                      ? 'Potencjalny konflikt'
                                      : 'Konflikt'}
                              </span>
  
                              <b>${escape(labels[conflict.type])}</b>
                          </div>
  
                          <div>
                              <b>Lp. ${a.lp}</b>
                              – ${escape(a.description)}
                              [${escape(a.floor)} / Z${a.slot}]
                          </div>
  
                          <div>
                              <b>Lp. ${b.lp}</b>
                              – ${escape(b.description)}
                              [${escape(b.floor)} / Z${b.slot}]
                          </div>
  
                          <hr class="my-2">
  
                          <div class="conflict-participants">
                  `;
  
                  conflict.participants.forEach(function (person) {
  
                      const numbers =
                          person.numberA == person.numberB
                              ? escape(person.numberA)
                              : escape(person.numberA) + ' / ' +
                                escape(person.numberB);
  
                      html += `
                          <div>
                              <b>${numbers}</b>
                              – ${escape(person.name)}
                          </div>
                      `;
                  });
  
                  html += '</div></div>';
              });
  
              // Rundy, dla których nie można pobrać uczestników
              if (response.unavailable.length) {
    
                  html += `
                      <div class="alert alert-secondary mt-3">
                          <b>Brak danych uczestników:</b>
                  `;
  
                  response.unavailable.forEach(function (round) {
                      html += `
                          <div>
                              Lp. ${round.lp}
                              – ${escape(round.description)}
                          </div>
                      `;
                  });
  
                  html += '</div>';
              }
  
              $content.html(html);
          },
  
          error: function(xhr, status) {
          
              const message = status === 'timeout'
                  ? 'Przekroczono czas oczekiwania. Baza danych może być chwilowo zablokowana przez program skrutinerski. Spróbuj ponownie.'
                  : (xhr.responseJSON?.message ?? xhr.statusText);
          
              $content.html(`
                  <div class="alert alert-danger">
                      <b>Błąd podczas sprawdzania programu.</b><br>
                      ${escape(message)}
                  </div>
              `);
          },
  
          complete: function () {
              $button.prop('disabled', false);
          }
      });
  });
  // Przesuwanie okna konfliktów
  $('#programConflictsModal').on('shown.bs.modal', function () {
  
      const $dialog = $(this).find('.modal-dialog');
  
      if (!$dialog.draggable('instance')) {
          $dialog.draggable({
              handle: '.modal-header',
              containment: 'window',
              cancel: 'button, input, a'
          });
      }
  });
  
  // =========================================================
  // Inicjalizacja widoku
  // =========================================================
  refresh();
});