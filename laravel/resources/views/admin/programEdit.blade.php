@extends('admin.master')

@section('title')
    Edycja Programu Turnieju
@stop

@section('content')
<div id="page-wrapper" class="container-fluid">

{{ html()->form('POST', route('admin.program.final'))->open() }}
  @csrf
  <div class="row mb-1">
      <div class="col-lg-12">
          <div class="page-header-break">PROGRAM TURNIEJU</div>
          <div class="d-flex justify-content-between align-items-center">

          <div class="d-flex align-items-center gap-3">
              <h1 class="h3 mb-0">Program turnieju</h1>

              {{ html()->button('Parametry')
                  ->type('button')
                  ->class('btn btn-light-blue button-menu')
                  ->attribute('data-bs-toggle','modal')
                  ->attribute('data-bs-target','.programParametersModal') }}
          </div>
          <div class="d-flex align-items-center gap-2 ms-auto">

            <button type="button"
                    id="splitRounds"
                    class="btn btn-primary"
                    hidden>
                <i class="fa fa-link"></i>&nbsp; Połącz
            </button>
            
            <button type="button"
                    id="unlinkRounds"
                    class="btn btn-warning"
                    hidden>
                <i class="fa fa-unlink"></i>&nbsp; Rozłącz
            </button>

            <button type="button"
                    id="checkConflicts"
                    class="btn btn-danger button-menu"
                    data-url="{{ route('admin.program.conflicts') }}">
                <i class="fa fa-exclamation-triangle"></i>&nbsp; Konflikty
            </button>            {{ html()->button('Zmień kolejność')
                ->type('button')
                ->id('startStop')
                ->class('btn btn-warning button-menu') }}

            {{ html()->button('Zmień nazwy')
                ->type('button')
                ->id('altNames')
                ->class('btn btn-warning button-menu') }}

            {{ html()->submit('Zatwierdź')
                ->id('submitButton1')
                ->class('btn btn-primary button-menu') }}

          </div>
        </div>
      </div>
  </div>
  @php
      $items = [];
      $maxDances = 1;
      foreach ([false, true] as $additional) {
          foreach (($additional ? ($additionalRounds ?? []) : ($program ?? [])) as $r) {
              $group = !$additional && $r->isDance ? ($r->executionGroup ?? null) : null;
              $key = $group ? 'G'.$group : 'R'.count($items);
              $items[$key][] = ['round' => $r, 'additional' => $additional];
              $maxDances = max($maxDances, count($r->dances ?? []));
          }
      }
  @endphp

  <div class="row">
    <div class="col-lg-12">
      <div class="table-responsive program-edit-wrapper">
        <table id="programEditTable" class="table table-bordered table-hover align-middle">
          <thead>
            <tr>
              <th class="p-1">Lp.</th>
              <th class="p-1">Parkiet</th>
              <th class="slot-column">Zestaw</th>
              <th class="p-1">
                <div class="d-flex justify-content-between">
                  <span>Runda @if(!empty($additionalRounds)) + dodatkowe rundy @endif</span>
                  <span>[ Prezentacji ]</span>
                </div>
              </th>
              <th class="p-1">Grup</th>
              <th colspan="{{ $maxDances }}" class="p-1">Tańce</th>
            </tr>
          </thead>

          @foreach($items as $item)
            <tbody class="program-item {{ count($item) > 1 ? 'grouped' : '' }}">
              @foreach($item as $entry)
                @php
                    $r = $entry['round'];
                    $additional = $entry['additional'];
                    $isDance = (bool) $r->isDance;
                    $floor = $isDance && !$additional ? ($r->floor ?? 'AB') : 'AB';
                    $group = $isDance && !$additional ? ($r->executionGroup ?? null) : null;
                    $slot = $group ? ($r->executionSlot ?? 1) : 1;
                    $alt = $r->alternative_description ?? $r->alt_description ?? '';
                    $couples = $r->couples ?? false;
                    $dances = $r->dances ?? [];
                    $roundId = 'r'.$loop->parent->index.'_'.$loop->index;
                @endphp
                <tr @class(['program-round', 'floor-b' => $floor === 'B']) data-is-dance="{{ $isDance ? 1 : 0 }}">
                  <td class="program-lp btn-circle fs-5 p-1">
                    @if($loop->first){{ $loop->parent->iteration }}.@endif
                  </td>
                  <td class="floor-cell p-1">
                    <input type="hidden" name="floor[]" class="floorInput" value="{{ $floor }}">
                    <input type="hidden" name="executionGroup[]" class="executionGroupInput" value="{{ $group }}">
                    @if($isDance)
                      @foreach(['A', 'B'] as $f)
                        <button type="button" data-floor="{{ $f }}"
                            @class(['floor-button', 'config-control', 'active' => $floor === $f])>{{ $f }}</button>
                      @endforeach
                    @endif
                  </td>
                  <td class="p-1">
                    <input type="number" name="executionSlot[]" class="slotInput config-control form-control form-control-sm"
                        min="1" value="{{ $slot }}" @if(!$group) hidden @endif>
                  </td>
                  <td @class(['round-description', 'p-1', 'text-muted' => !$isDance, 'text-primary' => $additional])>
                    <input type="hidden" name="roundId[]" value="{{ $roundId }}">
                    <input type="hidden" name="roundName[]" value="{{ $r->description }}">
                    <input type="hidden" name="isDance[]" value="{{ (int) $isDance }}">
                    <div class="d-flex justify-content-between">
                      <div>
                        <span @class(['description', 'text-decoration-line-through' => $couples == -1000])>{{ $r->description }}</span>
                        <div class="mt-0 ps-2">
                          <span class="alternativeDescription" @if($alt === '') hidden @endif>{{ $alt }}</span>
                          <input type="text" name="roundAlternativeName[]" class="alternativeInput form-control form-control-sm"
                              maxlength="50" value="{{ $alt }}" hidden>
                        </div>
                      </div>
                      <div class="alignright fs-5">
                        @if($couples && $couples != -1000)
                          [ {{ $couples }} ]
                        @endif
                      </div>
                    </div>
                  </td>
                  <td class="p-1">
                    <input type="number" name="groupId[]" class="groups config-control btn-blue-gray text-center font-12pt form-control"
                        min="{{ $additional ? 1 : 0 }}" max="99" value="{{ $r->groups ?? 1 }}" required>
                  </td>
                  @if($isDance)
                    @foreach($dances as $d)
                      @php
                          $name = is_array($d) ? $d['dance'] : $d;
                          $closed = !$additional && is_array($d) && !empty($d['closed']);
                          $danceKey = $roundId.$name;
                      @endphp
                      <td class="p-1">
                        <tablecell>
                          <input type="hidden" name="{{ $roundId }}DanceName[]" value="{{ $name }}">
                          <tc-dance>
                            <input type="checkbox" class="danceCheckbox" id="{{ $danceKey }}"
                                name="{{ $danceKey }}" value="1" @checked($closed)>
                            <label for="{{ $danceKey }}">&nbsp;{{ $name }}</label>
                          </tc-dance>
                          <tc-order>{{ is_array($d) ? ($d['order'] ?? '') : '' }}</tc-order>
                          <input type="hidden" name="order{{ $danceKey }}" value="{{ is_array($d) ? ($d['order'] ?? '') : '' }}">
                        </tablecell>
                      </td>
                    @endforeach
                    @for($i = count($dances); $i < $maxDances; $i++)
                      <td class="p-1">&nbsp;</td>
                    @endfor
                  @else
                    <td colspan="{{ $maxDances }}"></td>
                  @endif
                </tr>
              @endforeach
            </tbody>
          @endforeach
        </table>
      </div>
    </div>
  </div>
  {{ html()->form()->close() }}
</div>

  <div class="modal fade programParametersModal"
      tabindex="-1"
      aria-labelledby="saveParametersLabel"
      aria-hidden="true">
  
    {{ html()->form('GET', route('admin.program.save-parameters'))->open() }}
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
  
        <div class="modal-header">
          <h5 class="modal-title" id="saveParametersLabel">
            Parametry czasowe programu turnieju:
          </h5>
        </div>
  
        <div class="modal-body">
          <div class="mb-3 ekran">
  
            <div class="mb-2">
              {{ html()->input('number', 'intDurationStart', $layout->parameter1)
                  ->id('intDurationStart')
                  ->class('form-control d-inline-block text-center width_100px btn-light-blue ekran')
                  ->attribute('min', 0)
                  ->attribute('max', 60)
                  ->required() }}
              <span class="ms-2">[min] – otwarcie turnieju</span>
            </div>

            <div class="mb-2">
              {{ html()->input('number', 'intDurationElm', $layout->durationRound)
                  ->id('intDurationElm')
                  ->class('form-control d-inline-block text-center width_100px btn-light-blue ekran')
                  ->attribute('min', 0)
                  ->attribute('max', 300)
                  ->required() }}
              <span class="ms-2">[sec] – czas trwania tańca w eliminacjach</span>
            </div>
  
            <div class="mb-2">
              {{ html()->input('number', 'intDurationFin', $layout->durationFinal)
                  ->id('intDurationFin')
                  ->class('form-control d-inline-block text-center width_100px btn-light-blue ekran')
                  ->attribute('min', 0)
                  ->attribute('max', 300)
                  ->required() }}
              <span class="ms-2">[sec] – czas trwania tańca w rundzie finałowej</span>
            </div>
 
            <div class="mb-2">
              {{ html()->input('number', 'intDurationEnd', $layout->parameter2)
                  ->id('intDurationEnd')
                  ->class('form-control d-inline-block text-center width_100px btn-light-blue ekran')
                  ->attribute('min', 0)
                  ->attribute('max', 80)
                  ->required() }}
              <span class="ms-2">[min] – ogłoszenie wyników turnieju</span>
            </div>
  
          </div>
        </div>
      
        <div class="modal-footer">
          {{ html()->button('Anuluj')
              ->type('button')
              ->class('btn btn-warning button-menu ms-start')
              ->attribute('data-bs-dismiss','modal') }}
  
          {{ html()->submit('Zapisz')
              ->class('btn btn-primary button-menu ms-auto') }}
        </div>
  
      </div>
    </div>
    {{ html()->form()->close() }}
  </div>
  
  {{-- MODAL KONFLIKTÓW --}}
  <div class="modal fade" id="programConflictsModal"
     tabindex="-1"
     data-bs-backdrop="false"
     data-bs-focus="false"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">

        <div class="modal-header">
          <h5 class="modal-title">
            <i class="fa fa-exclamation-triangle"></i>
            Konflikty w programie turnieju
          </h5>

          <button type="button"
                  class="btn-close"
                  data-bs-dismiss="modal">
          </button>
        </div>

        <div class="modal-body" id="programConflictsContent">
          Trwa sprawdzanie programu...
        </div>

        <div class="modal-footer">
          <button type="button"
                  class="btn btn-primary button-menu"
                  data-bs-dismiss="modal">
            Zamknij
          </button>
        </div>

      </div>
    </div>
  </div>

@stop

@section('customScripts')
    <link rel="stylesheet" href="{{ asset('css/adminProgramEdit.css') }}">
    <script src="{{ asset('js/adminProgramEdit.js') }}"></script>
@stop
