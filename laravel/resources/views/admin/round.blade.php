@extends('admin.master')

@section('title')
    Aktualna runda
@stop

@section('content')
  <link rel="stylesheet" href="{{ asset('css/adminRound.css') }}?v=points3">
  <div id="page-wrapper" class="container-fluid">
    {{-- Nagłówek rundy --}}
    <div class="row">
        <div class="col-lg-12">

            @if($round != null)
                <div class="d-flex justify-content-between align-items-center mt-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        @if($prevRoundIdFromDB > 0)
                            <a href="{{ $baseURI }}/admin/roundFromDb/{{ $prevRoundIdFromDB }}"
                               class="btn btn-secondary btn-sm"
                               title="Poprzedni punkt programu"
                               aria-label="Poprzedni punkt programu"
                               role="button">
                                <i class="fa fa-step-backward"></i>
                            </a>
                        @endif
                        <h1 class="h3 mb-0 d-flex align-items-center gap-3">
                            {{ $roundDescription }}
                        
                            @if($danceName)
                                <span class="round-current-dance">
                                    {{ $danceName }}
                                </span>
                            @endif
                        </h1>
                    </div>
                    @if($nextRoundIdFromDB > 0)
                        <a href="{{ $baseURI }}/admin/roundFromDb/{{ $nextRoundIdFromDB }}"
                           class="btn btn-secondary btn-sm"
                           title="Następny punkt programu"
                           aria-label="Następny punkt programu"
                           role="button">
                            <i class="fa fa-step-forward"></i>
                        </a>
                    @endif
                </div>

                <div class="mb-2 d-flex flex-wrap align-items-center gap-2">
                    @include('admin.roundParticipantButtons')

                    @if($roundDescription[0] != 'F' && count($roundModalSections ?? []) <= 1)
                        <span class="ms-2">
                            <i class="fa fa-lg fa-sign-out fa-fw" aria-hidden="true"></i>
                        </span>
                        <button class="btn btn-deep-orange d-inline-flex align-items-center" type="button">
                            Awans
                            <span class="badge rounded-pill bg-danger ms-2 fs-6">
                                {{ $votes }}
                            </span>
                        </button>
                    @endif
                </div>

                <div class="alternativeDescription mb-3">
                    {{ $roundAlternativeDescription }}
                </div>
            @endif

            @else
                <div class="d-flex justify-content-between align-items-center mt-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        @if($prevRoundIdFromDB > 0)
                            <a href="{{ $baseURI }}/admin/roundFromDb/{{ $prevRoundIdFromDB }}"
                               class="btn btn-secondary btn-sm"
                               title="Poprzedni punkt programu"
                               aria-label="Poprzedni punkt programu"
                               role="button">
                                <i class="fa fa-step-backward"></i>
                            </a>
                        @endif

                        <h1 class="h3 mb-0">
                            {{ $roundDescription }}
                        </h1>
                    </div>
                    @if($nextRoundIdFromDB > 0)
                        <a href="{{ $baseURI }}/admin/roundFromDb/{{ $nextRoundIdFromDB }}"
                           class="btn btn-secondary btn-sm"
                           title="Następny punkt programu"
                           aria-label="Następny punkt programu"
                           role="button">
                            <i class="fa fa-step-forward"></i>
                        </a>
                    @endif
                </div>

                <div class="alternativeDescription mb-3">
                    {{ $roundAlternativeDescription }}
                </div>
            @endif

        </div>
    </div>

    {{-- ALERTY --}}
    @if(session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show mt-2" role="alert">
            <strong>ZAPISANE</strong> {{ session('success', '') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Zamknij"></button>
        </div>
    @endif

    @if(session()->has('alert'))
        <div class="alert alert-danger alert-dismissible fade show mt-2" role="alert">
            <h3 class="mb-0">
                <strong>BŁĄD!</strong> {{ session('alert', '') }}
            </h3>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Zamknij"></button>
        </div>
    @endif

    {{-- Typowania całego połączonego punktu programu --}}
    @php
      $matrixColumns = $roundMatrix['columns'] ?? [];
      $matrixRows = $roundMatrix['rows'] ?? [];
      $matrixPanels = $roundMatrix['panels'] ?? [];
      $matrixCategories = $roundMatrix['categories'] ?? [];
      $multiPanel = count($matrixPanels) > 1;
    @endphp
    @include('admin.roundCategorySummary')
    @if(count($matrixColumns) && count($matrixRows))
      <div class="table-responsive mt-3">
        <table id="roundJudgeMatrix" class="table table-bordered align-middle mb-2">
          <thead>
            <tr>
              <th class="matrix-empty-heading">
                @if($multiPanel)
                  <div class="matrix-panel-headings">
                    @foreach($matrixPanels as $panel)
                      <span class="matrix-panel-label matrix-panel-{{ $panel['index'] == 0 ? 'a' : ($panel['index'] == 1 ? 'b' : 'other') }}">
                        {{ $panel['label'] }}
                      </span>
                    @endforeach
                  </div>
                @endif
              </th>
              @foreach($matrixColumns as $column)
                @php $columnPanel = $matrixPanels[$column['panelKey'] ?? ''] ?? null; @endphp
                <th scope="col"
                    class="matrix-dance-heading {{ $column['id'] == $localRoundId ? 'matrix-current' : '' }} {{ !empty($column['closed']) ? 'matrix-closed' : '' }}"
                    data-dance-id="{{ $column['id'] }}"
                    title="{{ $column['description'] }}{{ $multiPanel && $columnPanel ? ' | Panel '.$columnPanel['label'] : '' }}">
                  {{ $column['dance'] }}
                </th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach($matrixRows as $row)
              @php
                $judge = $row['judge'];
                $panel = $matrixPanels[$row['panelKey']];
                $panelClass = $panel['index'] == 0 ? 'a' : ($panel['index'] == 1 ? 'b' : 'other');
                $panelSpecific = $multiPanel && count($row['panelKeys']) == 1;
              @endphp
              <tr data-judge-key="{{ $row['key'] }}"
                  data-judge-sign="{{ $row['sign'] }}"
                  class="{{ $panelSpecific && $panel['index'] % 2 == 1 ? 'matrix-panel-shift' : '' }}">
                <td class="matrix-judge">
                  <div class="matrix-judge-content d-flex align-items-center gap-2">
                    <span class="btn btn-primary {{ $panelSpecific ? 'matrix-panel-judge matrix-panel-'.$panelClass : '' }}">
                      <i class="fa fa-user me-1" aria-hidden="true"></i>
                      <span class="badge rounded-pill bg-light text-dark">{{ $row['sign'] }}</span>
                    </span>
                    <span class="matrix-battery"></span>
                    <a class="btn btn-dorange matrix-password"
                       href="{{ $baseURI }}/admin/password/{{ $judge->id ?? 0 }}/false"
                       @if(empty($judge->without_pass) || empty($judge->id)) hidden @endif>
                      USTAW HASŁO
                    </a>
                    <span class="font-14pt matrix-judge-name">
                      {{ $judge->lastName }} {{ $judge->firstName }}
                    </span>
                  </div>
                </td>
                @foreach($matrixColumns as $column)
                  <td class="matrix-vote-cell {{ $column['id'] == $localRoundId ? 'matrix-current' : '' }}">
                    @if($column['panelKey'] !== null && in_array($column['panelKey'], $row['panelKeys'], true))
                      <button type="button"
                              class="matrix-vote matrix-unknown judgeResultsButton"
                              data-dance-id="{{ $column['id'] }}"
                              data-dance-name="{{ $column['dance'] }}"
                              data-dance-description="{{ $column['description'] }}"
                              data-panel-key="{{ $column['panelKey'] }}"
                              data-panel-label="{{ $multiPanel ? $matrixPanels[$column['panelKey']]['label'] : '' }}"
                              data-judge-sign="{{ $row['sign'] }}"
                              data-judge-name="{{ $judge->lastName }} {{ $judge->firstName }}"
                              data-bs-toggle="modal"
                              data-bs-target=".judgeResults"
                              aria-label="Oczekiwanie na dane"
                              disabled>
                        <i class="fa fa-minus" aria-hidden="true"></i>
                      </button>
                    @endif
                  </td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
    <div id="roundPollingStatus" class="text-danger small mb-2" role="status" hidden></div>

    @if($roundIdFromDB == 0)
      <div class="row mt-3">
        <div class="col-lg-12">
          <div class="d-flex justify-content-end gap-2">
              @if(count($roundsToUndo) > 0)
                <button type="button"
                        class="btn btn-danger button-menu"
                        data-bs-toggle="modal"
                        data-bs-target=".roundUndoModal">
                  Powtórz taniec
                </button>
              @else
                <button type="button"
                        class="btn btn-danger button-menu"
                        data-bs-toggle="modal"
                        data-bs-target=".roundUndoModal"
                        disabled>
                  Powtórz taniec
                </button>
              @endif
              @if($localRoundId)
              <a class="confirmation"
                 href="{{ $baseURI }}/admin/round/forceCloseDance/{{ $localRoundId }}">
                  <button type="button" class="btn btn-warning button-menu">
                    Zakończ taniec
                  </button>
              </a>
              @endif
              @if(count($roundsToClose) > 0)
                <button type="button"
                        class="btn btn-success button-menu"
                        data-bs-toggle="modal"
                        data-bs-target=".roundCloseModal">
                  Zapisz rundę
                </button>
              @else
                <button type="button"
                        class="btn btn-success button-menu"
                        data-bs-toggle="modal"
                        data-bs-target=".roundCloseModal"
                        disabled>
                  Zapisz rundę
                </button>
              @endif
          </div>
        </div>
      </div>
    @endif
  </div> {{-- /#page-wrapper --}}

  <div class="modal fade roundCloseModal" tabindex="-1" aria-labelledby="roundCloseModalLabel" aria-hidden="true">
      {{ html()->form('POST', route('admin.round.close'))->open() }}
        @csrf
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="roundCloseModalLabel">Zapisz rundę</h5>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label for="roundToClose" class="form-label">Wybierz rundę do zapisania</label>
                <select name="roundToClose" id="roundToClose" class="form-select">
                  @foreach($roundsToClose->reverse() as $roundToClose)
                    <option value="{{ $roundToClose->id }}">
                      {{ $roundToClose->description }}
                    </option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button"
                      class="btn btn-warning button-menu ms-start"
                      data-bs-dismiss="modal">
                Anuluj
              </button>
              {{ html()->submit('Zapisz')->class('btn btn-primary button-menu ms-auto') }}
            </div>
        </div>
      </div>
      {{ html()->form()->close() }}
  </div>

  <div class="modal fade roundUndoModal" tabindex="-1" aria-labelledby="roundUndoModalLabel" aria-hidden="true">
    {{ html()->form('POST', route('admin.round.undo'))->open() }}
      @csrf
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="roundUndoModalLabel">Powtórz taniec</h5>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label for="roundToUndo" class="form-label">Wybierz kategorię i taniec do powtórzenia:</label>
              <select name="roundToUndo" id="roundToUndo" class="form-select">
                <option selected disabled hidden>— wybierz —</option>
                  @foreach($roundsToUndo->reverse() as $roundToUndo)
                    <option value="{{ $roundToUndo->id }}">
                      {{ $roundToUndo->description }}, {{ $roundToUndo->dance }}
                    </option>
                  @endforeach
                </select>
              </div>
          </div>
          <div class="modal-footer">
            <button type="button"
                    class="btn btn-warning button-menu ms-start"
                    data-bs-dismiss="modal">
              Anuluj
            </button>
            {{ html()->submit('Powtórz taniec')->class('btn btn-primary button-menu ms-auto') }}
          </div>
      </div>
    </div>
    {{ html()->form()->close() }}
  </div>

  <div class="modal fade judgeResults" tabindex="-1" aria-labelledby="judgeResultsLabel" aria-hidden="true">
    {{ html()->form('POST', route('admin.round.undo'))->id('judgeUndoForm')->open() }}
     @csrf
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="judgeResultsLabel">Typowania sędziego</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
        </div>
        <div class="modal-body">
          <div><label id="judgeResultsSign" class="fw-bold"></label></div>
          <div><label id="judgeResultsRound">{{ $roundDescription }}, {{ $danceName }}</label></div>
          <div id="judgeResultsVotes" class="mt-2"></div>
          <input type="hidden" name="roundToUndo" id="roundToUndoJudge" value="">
          <input type="hidden" id="judgeToUndo" name="judgeToUndo" value="">
          </div>
        <div class="modal-footer">
          <button type="button"
                  class="btn btn-warning button-menu ms-start"
                  data-bs-dismiss="modal">
            Anuluj
          </button>
          {{ html()->submit('Cofnij typowania')
                  ->id('judgeUndoButton')
                  ->attribute('disabled', true)
                  ->class('btn btn-danger button-menu ms-auto') }}
        </div>
      </div>
    </div>
    {{ html()->form()->close() }}
  </div>

  @include('admin.roundParticipantsModals')

@stop

@section('customScripts')
  <script>
    var adminRefreshTimer = @json(config('ptt.adminRefreshTimer', 5000));
    var roundMatrixSignature = @json($roundMatrix['signature'] ?? '');
    var roundIdFromDB = @json($roundIdFromDB);
    var localRoundId = @json($localRoundId);
    var baseURI = @json($baseURI);
    var roundDescription = @json($roundDescription);
    var roundName = @json($roundDescription . ($danceName ? ', ' . $danceName : ''));
  </script>
  <script src="{{ asset('js/adminRound.js') }}?v=panels2"></script>
  <script>
    function printModal(selector) {
      const modal = document.querySelector(selector);
    
      if( !modal ) 
        return;
    
      const title = modal.querySelector('.modal-title').innerHTML;
      const content = modal.querySelector('.modal-body').innerHTML;
    
      const printWindow = window.open('', '_blank', 'width=900,height=700');
    
      if( !printWindow ) {
        alert('Przeglądarka zablokowała okno drukowania.');
        return;
      }
    
      printWindow.document.write(`
        <!DOCTYPE html>
        <html lang="pl">
        <head>
          <meta charset="UTF-8">
          <title>Wydruk</title>
          <style>
            @page { size: A4 portrait; margin: 12mm; }
          
            body {
              font-family: Times New Roman, sans-serif;
              font-size: 14pt;
              color: #000;
            }
          
            h2 {
              text-align: center;
              font-size: 16pt;
              margin-bottom: 10px;
            }
          
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #000; padding: 3px 5px; }
            th { background-color: #eee; }
            tr { break-inside: avoid; }
            .text-center { text-align: center; }
            .font-14pt { font-size: 14pt; }
            .font-print-18pt { font-size: 18pt !important; }
            .dance-groups-table,
            .couples-table {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                border-radius: 0 10px 10px 10px;
                overflow: hidden;
                border: 1px solid #999;
                margin-bottom: 1px;
            }
            
            .dance-groups-table td,
            .couples-table td,
            .couples-table th {
                border: none;
                border-bottom: 1px solid #c5cdd5;
                padding: 1px 2px;
                vertical-align: top;
            }
            
            .dance-groups-table tr:last-child td,
            .couples-table tr:last-child td {
                border-bottom: none;
            }
            
            .dance-groups-table td[rowspan] {
                border-bottom: none;
            }
            
            .couples-table th {
                background-color: #eee;
                font-weight: bold;
            }
            
            .couples-table tr {
                break-inside: avoid;
            }
            
            .couples-table td:first-child {
                vertical-align: middle;
            }
          </style>
        </head>
        <body>
          <h2>${title}</h2>
          ${content}
        </body>
        </html>
      `);

      printWindow.document.close();

      printWindow.onafterprint = function() {
        printWindow.close();
      };
      printWindow.focus();
      printWindow.print();
    }
  </script>
@stop
