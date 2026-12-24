@if(count($roundModalSections ?? []) > 1)
  <div class="matrix-categories round-category-summary mt-2">
    @foreach($roundModalSections as $section)
      @php
        // Powiązanie poprzez ID tańca, nie przez nazwę ani literę parkietu.
        $column = collect($matrixColumns ?? [])->firstWhere('id', $section['infoDanceId']);
        $categoryPanel = $matrixPanels[$column['panelKey'] ?? ''] ?? null;
      @endphp
      <div class="matrix-category">
        <div class="round-category-name">
          @if(($multiPanel ?? false) && $categoryPanel)
            <span class="matrix-panel-label matrix-panel-{{ $categoryPanel['index'] == 0 ? 'a' : ($categoryPanel['index'] == 1 ? 'b' : 'other') }}">
              {{ $categoryPanel['label'] }}
            </span>
          @endif
          <span>{{ $section['description'] }}</span>
        </div>

        <div class="round-category-stats">
          @php
            $isFinal = str_starts_with(
              mb_strtoupper(trim($section['description']), 'UTF-8'),
              'FIN'
            );
          @endphp
          
          <button type="button" class="round-category-stat"
                  data-bs-toggle="modal"
                  data-bs-target="#roundGroups-{{ $section['infoDanceId'] }}">
            {{ $isFinal ? 'Numery' : 'Grupy' }}
            <span class="badge rounded-pill bg-light text-dark">
              {{ $isFinal
                  ? ($section['participantCount'] ?? '—')
                  : ($section['groupCount'] ?? '—') }}
            </span>
          </button>
          <button type="button" class="round-category-stat round-category-participants"
                  data-bs-toggle="modal"
                  data-bs-target="#roundCouples-{{ $section['infoDanceId'] }}"
                  title="Uczestnicy: {{ $section['description'] }}"
                  aria-label="Uczestnicy: {{ $section['description'] }}">
            <i class="fa fa-female" aria-hidden="true"></i>
            <i class="fa fa-male" aria-hidden="true"></i>
            <span class="badge rounded-pill bg-light text-dark">{{ $section['participantCount'] ?? '—' }}</span>
          </button>

          @if($section['showAdvance'])
            <span class="round-category-arrow">
              <i class="fa fa-sign-out" aria-hidden="true"></i>
            </span>
            <span class="round-category-stat round-category-advance"
                  title="Liczba typowań na awans">
              Awans <span class="badge rounded-pill bg-light text-dark">{{ $section['votes'] ?? '—' }}</span>
            </span>
          @else
            <span class="round-category-advance-space" aria-hidden="true"></span>
          @endif
        </div>
      </div>
    @endforeach
  </div>
@elseif(count($matrixCategories ?? []) > 1)
  {{-- Zachowanie dotychczasowej listy opisów jako fallback. --}}
  <div class="matrix-categories mt-2">
    @foreach($matrixCategories as $category)
      @php $categoryPanel = $matrixPanels[$category['panelKey'] ?? ''] ?? null; @endphp
      <div class="matrix-category">
        @if(($multiPanel ?? false) && $categoryPanel)
          <span class="matrix-panel-label matrix-panel-{{ $categoryPanel['index'] == 0 ? 'a' : ($categoryPanel['index'] == 1 ? 'b' : 'other') }}">
            {{ $categoryPanel['label'] }}
          </span>
        @endif
        {{ $category['description'] }}
      </div>
    @endforeach
  </div>
@endif
