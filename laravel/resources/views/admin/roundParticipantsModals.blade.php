@php
  $modalSections = $roundModalSections ?? [];
  $multiRound = count($modalSections) > 1;

  if (!$multiRound) {
    $modalSections = [[
      'description' => $roundDescription,
      'floor' => null,
      'names' => $names ?: [],
      'dances' => $dances ?: [],
      'participantCount' => $couples ?: null,
      'participantWarning' => '',
      'groupsWarning' => '',
    ]];
  }
@endphp

@foreach($modalSections as $section)
  @php
    $modalKey = $multiRound ? (int) $section['infoDanceId'] : 'single';
    $couplesModalId = 'roundCouples-'.$modalKey;
    $groupsModalId = 'roundGroups-'.$modalKey;
    $categoryTitle = $section['description'];
    if ($multiRound && in_array($section['floor'], ['A', 'B'], true)) {
      $categoryTitle .= ' (Parkiet '.$section['floor'].')';
    }
    $isFinal = str_starts_with(
  mb_strtoupper(trim($section['description']), 'UTF-8'), 'FIN');

  $finalNumbers = [];
  
  if ($isFinal) {
    foreach ($section['dances'] as $danceData) {
      foreach ($danceData->couples ?? [] as $group) {
        foreach ($group as $couple) {
          $finalNumbers[] = $couple->number;
        }
      }
    }
  
    if (empty($finalNumbers)) {
      foreach ($section['names'] as $couple) {
        $finalNumbers[] = $couple->number;
      }
    }
  
    $finalNumbers = array_unique($finalNumbers);
    sort($finalNumbers, SORT_NATURAL);
  }
  @endphp

  {{-- Uczestnicy – oddzielne okno dla każdej kategorii --}}
  <div class="modal fade showCouplesModal" id="{{ $couplesModalId }}" tabindex="-1"
       aria-labelledby="{{ $couplesModalId }}-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h4 class="modal-title" id="{{ $couplesModalId }}-title">
            <b>Uczestnicy – {{ $categoryTitle }}</b>
            @if($section['participantCount'] !== null)
              <span style="display: block; font-size: 0.85em; margin-top: 4px;">
                Liczba uczestników: {{ $section['participantCount'] }}
              </span>
            @endif
          </h4>
          <button type="button" class="btn btn-primary button-menu"
                  onclick="printModal('#{{ $couplesModalId }}')">
            <i class="fa fa-print"></i>&nbsp; Drukuj
          </button>
          <button type="button" class="btn-close ms-2" data-bs-dismiss="modal"
                  aria-label="Zamknij"></button>
        </div>
        <div class="modal-body">
          @forelse($section['names'] as $couple)
            <table class="table table-striped table-bordered couples-table mb-1">
              <tbody class="btn-lblue-gray">
                <tr>
                  <td class="text-center align-middle font-print-18pt" style="width: 10%;">
                    <strong>{{ $couple->number }}</strong>
                  </td>
                  <td style="width: 50%; vertical-align: middle;">
                    {{ $couple->firstNameA }} {{ $couple->lastNameA }}
                  
                    @php
                      $firstNameB = trim(str_replace('*', '', $couple->firstNameB ?? ''));
                      $lastNameB = trim(str_replace('*', '', $couple->lastNameB ?? ''));
                    @endphp
                  
                    @if($firstNameB !== '' || $lastNameB !== '')
                      <br>
                      {{ $firstNameB }} {{ $lastNameB }}
                    @endif
                  </td>
                  <td style="width: 40%;">
                    {{ $couple->club }}
                    @if($couple->country)
                      <br>
                      {{ $couple->country }}
                    @endif
                  </td>
                </tr>
              </tbody>
            </table>
          @empty
            @if($section['participantWarning'] === '')
              <p class="mb-2">Brak dostępnej listy uczestników.</p>
            @endif
          @endforelse

          @if($section['participantWarning'] !== '')
            <p class="text-warning-emphasis mb-2">{{ $section['participantWarning'] }}</p>
          @endif
        </div>
      </div>
    </div>
  </div>

  {{-- Grupy – drukujemy wyłącznie zawartość okna tej kategorii --}}
  <div class="modal fade showGroupsModal" id="{{ $groupsModalId }}" tabindex="-1"
       aria-labelledby="{{ $groupsModalId }}-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="{{ $groupsModalId }}-title">
            {{ $isFinal ? 'Numery startowe' : 'Grupy' }} – {{ $categoryTitle }}
          
            <span style="display: block; font-size: 0.85em; margin-top: 4px;">
              Liczba uczestników:
              {{ $isFinal
                  ? (count($finalNumbers) ?: '—')
                  : ($section['participantCount'] ?? '—') }}
            </span>
          </h5>
          <button type="button" class="btn btn-primary button-menu"
                  onclick="printModal('#{{ $groupsModalId }}')">
            <i class="fa fa-print"></i>&nbsp; Drukuj
          </button>
          <button type="button" class="btn-close ms-2" data-bs-dismiss="modal"
                  aria-label="Zamknij"></button>
        </div>
        <div class="modal-body">
          @if($isFinal)
            @if(!empty($finalNumbers))
              <div style="font-size: 22pt; font-weight: 700; line-height: 1.6;">
                Numery: {{ implode(', ', $finalNumbers) }}
              </div>
            @else
              <p>Brak dostępnych numerów startowych.</p>
            @endif
          @else

          @forelse($section['dances'] as $name => $danceData)
            <table class="table table-sm mb-2 dance-groups-table">
              <tbody class="btn-lblue-gray">
                @if($danceData && !empty($danceData->couples))
                  @foreach($danceData->couples as $group)
                    <tr class="font-14pt">
                      @php
                        $groupCount = count($danceData->couples);
                        $hideDance = $name === 'Stałe' && $groupCount === 1;
                      @endphp
                      
                      @if($loop->first && !$hideDance)
                        <td rowspan="{{ $groupCount }}"
                            class="text-center align-top" style="width: 60px;">
                          <strong>{{ $name }}</strong>
                        </td>
                      @endif
                      
                      <td colspan="{{ $hideDance ? 2 : 1 }}"
                          style="width: 120px; white-space: nowrap;">
                        @if($groupCount > 1)
                          Grupa {{ $loop->iteration }} [{{ count($group) }}]:
                        @else
                          Numery:
                        @endif
                      </td>
                      <td>
                        @foreach($group as $couple)
                          {{ $couple->number }}@if(!$loop->last), @endif
                        @endforeach
                      </td>
                    </tr>
                  @endforeach
                @else
                  <tr class="font-14pt">
                    <td class="text-center" style="width: 60px;">
                      <strong>{{ $name }}</strong>
                    </td>
                    <td colspan="2">Brak podziału na grupy</td>
                  </tr>
                @endif
              </tbody>
            </table>
          @empty
            @if($section['groupsWarning'] === '')
              <p class="mb-2">Brak danych grup.</p>
            @endif
          @endforelse

          @if($section['groupsWarning'] !== '')
            <p class="text-warning-emphasis mb-2">{{ $section['groupsWarning'] }}</p>
          @endif
        @endif
        </div>
      </div>
    </div>
  </div>
@endforeach
