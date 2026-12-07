@extends('admin.master')

@section('title')
  Program
@stop

@section('content')

  @php
    // Grupowanie rund na potrzeby wyświetlania
    $programItems = [];
    $executionGroups = [];

    foreach ($program as $programKey => $programRound) {
        $group = $programRound->executionGroup ?? null;
        if ($group !== null && $group !== '') {
            if (!isset($executionGroups[$group])) {
                $executionGroups[$group] = count($programItems);
                $programItems[] = [
                    'group' => $group,
                    'rounds' => [],
                ];
            }
            $programItems[$executionGroups[$group]]['rounds'][$programKey]
                = $programRound;
        } else {
            $programItems[] = [
                'group' => null,
                'rounds' => [
                    $programKey => $programRound,
                ],
            ];
        }
    }
    
  @endphp

  <div id="page-wrapper">
    @if($cmd == false)
      {{ html()->form('POST', route('admin.program.final'))->open() }}
      @csrf
    @else
      {{ html()->form('GET', route('admin.program.categories', ['type' => 'something']))->open() }}
    @endif

    <div class="row">
      <div class="col-lg-12">
        <h1 class="page-header">
          @if($cmd == false)
            Podgląd programu
          @else
            Podgląd nowego programu
          @endif

          <div class="pull-right">
            {!! html()->submit('Zatwierdź')
                ->id('submitButton1')
                ->class('btn btn-primary button-menu') !!}
          </div>
        </h1>
      </div>
    </div>

    {{-- Przekazanie parametrów czasowych --}}
    {!! html()->hidden('stTime', $layoutData['startTime'] ?? '10:00:00') !!}
    {!! html()->hidden('intDurationElm', $layoutData['durationRound'] ?? 105) !!}
    {!! html()->hidden('intDurationFin', $layoutData['durationFinal'] ?? 120) !!}
    {!! html()->hidden('parameter1', $layoutData['parameter1'] ?? '') !!}
    {!! html()->hidden('parameter2', $layoutData['parameter2'] ?? '') !!}

    <div class="row">
      <div class="col-lg-12">
        <div class="table-responsive">
          <table class="table table-bordered table-hover program-temp-table">
            <thead>
              <tr>
                <th class="program-lp">Lp.</th>
                <th class="p-0">
                  <table class="program-rounds-table">
                    <colgroup>
                      <col class="program-round-cell">
                      <col class="program-floor-cell">
                      <col class="program-slot-cell">
                      <col class="program-dances-cell">
                    </colgroup>
                    <tr>
                      <td>Runda</td>
                      <td class="program-floor-cell">Parkiet</td>
                      <td class="program-slot-cell">Zestaw</td>
                      <td class="program-dances-cell">Tańce</td>
                    </tr>
                  </table>
                </th>
              </tr>
            </thead>

            <tbody id="sortable1" class="connectedSortable">

              @foreach($programItems as $item)
                <tr class="program-item">
                  {{-- Jeden numer LP dla całego punktu --}}
                  <td class="program-lp btn-circle fs-5">
                    {{ $loop->iteration }}.
                  </td>

                  <td @class([
                      'p-0',
                      'program-group' => $item['group'] !== null
                  ])>

                    <table class="program-rounds-table">
                      <colgroup>
                        <col class="program-round-cell">
                        <col class="program-floor-cell">
                        <col class="program-slot-cell">
                        <col class="program-dances-cell">
                      </colgroup>
                      <tbody>
                        @php $previousSlot = null; @endphp
                        @foreach($item['rounds'] as $programKey => $programRound)
                          @php
                            $floor = $programRound->floor ?? 'AB';
                            $group = $programRound->executionGroup ?? null;
                            $slot = $programRound->executionSlot ?? 1;

                            $newSlot = $previousSlot !== null
                                && $previousSlot != $slot;
                            $previousSlot = $slot;
                          @endphp
                          <tr @class(['new-slot' => $newSlot])>
                            {{-- Opis rundy --}}
                            <td
                              @if($programRound->isDance && isset($programRound->bg_color))
                                style="background-color: {{ $programRound->bg_color }};"
                              @elseif(!$programRound->isDance)
                                class="text-muted"
                              @endif
                            >
                              {{ $programRound->description }}
                              <span class="alternativeDescription"
                                @if(empty($programRound->alt_description)) hidden @endif>
                                {{ $programRound->alt_description ?? '' }}
                              </span>

                              {{-- Dotychczasowe dane --}}
                              {!! html()->hidden('roundId[]', $programKey) !!}
                              {!! html()->hidden('roundName[]', $programRound->description) !!}
                              {!! html()->hidden('isDance[]', (int)$programRound->isDance) !!}
                              {!! html()->hidden('roundAlternativeName[]', $programRound->alt_description ?? '') !!}

                              {{-- Nowe dane --}}
                              {!! html()->hidden('floor[]', $floor) !!}
                              {!! html()->hidden('executionGroup[]', $group ?? '') !!}
                              {!! html()->hidden('executionSlot[]', $slot) !!}

                            </td>

                            {{-- Parkiet --}}
                            <td class="program-floor-cell">

                              @if($floor === 'A')
                                <span class="program-floor program-floor-a">A</span>
                              @elseif($floor === 'B')
                                <span class="program-floor program-floor-b">B</span>
                              @endif

                            </td>

                            {{-- Zestaw --}}
                            <td class="program-slot-cell">

                              @if($group !== null && $group !== '')
                                <span class="program-slot">{{ $slot }}</span>
                              @endif

                            </td>

                            {{-- Tańce --}}
                            <td class="program-dances-cell">
                            
                              @if($programRound->isDance)
                            
                                @foreach(($programRound->dances ?? []) as $danceKey => $programRoundDance)
                            
                                  {!! html()->hidden(
                                      "{$programKey}DanceName[]",
                                      $programRoundDance
                                  ) !!}
                            
                                  @if($cmd == false)
                            
                                    @php
                                      $dbRound = \App\Round::where(
                                          'description',
                                          trim($programRound->description)
                                      )
                                      ->where('dance', $programRoundDance)
                                      ->first();
                            
                                      $isClosed = $dbRound !== null
                                          && $dbRound->closed == 1;
                                    @endphp
                            
                                    <label class="program-dance">
                            
                                      {!! html()->checkbox(
                                          "{$programKey}{$programRoundDance}",
                                          $isClosed,
                                          1
                                      ) !!}
                            
                                      <span>{{ $programRoundDance }}</span>
                            
                                    </label>
                            
                                  @else
                            
                                    <span class="program-dance">
                                      {{ $programRoundDance }}
                                    </span>
                            
                                  @endif
                            
                                @endforeach
                            
                              @endif
                            
                            </td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="row">
      <div class="col-lg-12">
        <div class="pull-right">
          {!! html()->submit('Zatwierdź')
              ->id('submitButton2')
              ->class('btn btn-primary button-menu') !!}
        </div>
      </div>
    </div>

    {!! html()->form()->close() !!}

    {{-- Zachowanie oryginalnego programu w sesji --}}
    @php
      session()->put('new_program', $program);
    @endphp

  </div>

@stop

@section('customScripts')

  <script>
    $(function() {

      function renumber() {
        $('#sortable1 > tr.program-item').each(function(i) {
          $(this).children('td.program-lp').text((i + 1) + '.');
        });
      }

      $('#sortable1').sortable({

        items: '> tr.program-item',
        cancel: 'input, label, button, select, textarea',
        axis: 'y',
        placeholder: 'program-sortable-placeholder',
        forcePlaceholderSize: true,

        helper: function(event, tr) {

          var $originals = tr.children();
          var $helper = tr.clone();

          $helper.children().each(function(index) {
            $(this).width($originals.eq(index).width());
          });

          return $helper;
        },

        start: function(event, ui) {
          ui.placeholder.height(ui.item.outerHeight());
          ui.item.css('opacity', '0.7');
        },

        update: function(event, ui) {
          renumber();
        },

        stop: function(event, ui) {
          ui.item.css('opacity', '');
          renumber();
        }

      }).disableSelection();

    });
  </script>

@stop