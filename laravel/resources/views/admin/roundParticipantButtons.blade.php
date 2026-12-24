{{-- Przy pojedynczej kategorii zachowujemy dotychczasowe przyciski.
     Przy połączonych kategoriach przyciski są w roundCategorySummary. --}}
@if(!empty($round) && count($roundModalSections ?? []) <= 1)
 @php
  $isFinal = str_starts_with(
    mb_strtoupper(trim($roundDescription), 'UTF-8'),
    'FIN'
  );
  @endphp

  <button class="btn btn-primary d-inline-flex align-items-center"
        type="button"
        data-bs-toggle="modal"
        data-bs-target="#roundGroups-single">
  {{ $isFinal ? 'Numery' : 'Grupy' }}
    <span class="badge rounded-pill bg-light text-dark ms-2 fs-6">
      {{ $isFinal ? ($couples ?: '—') : ($groups[$danceName] ?? '—') }}
    </span>
  </button>

  <button class="btn btn-primary d-inline-flex align-items-center"
          type="button" data-bs-toggle="modal"
          data-bs-target="#roundCouples-single"
          aria-label="Uczestnicy">
    <i class="fa fa-female fa-lg me-1" aria-hidden="true"></i>
    <i class="fa fa-male fa-lg me-2" aria-hidden="true"></i>
    <span class="badge rounded-pill bg-light text-dark fs-6">
      {{ $couples ?: '—' }}
    </span>
  </button>
@endif
