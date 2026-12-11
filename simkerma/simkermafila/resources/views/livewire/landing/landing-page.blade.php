<div>
    <div class="header-section">
        <h2>Publikasi SIMKERMA</h2>
        <p>Kumpulan laporan Case Study, publikasi Press Release, dan daftar Mitra institusi kami.</p>
    </div>

    <div class="tabbed-panel">
        <div class="tab-list" role="tablist">
            <button wire:click.prevent="$set('activeTab', 'caseStudies')" type="button"
                class="tab-button {{ $activeTab === 'caseStudies' ? 'active' : '' }}">
                Case Study
                <span class="tab-count">{{ $caseStudyCount }}</span>
            </button>
            <button wire:click.prevent="$set('activeTab', 'pressReleases')" type="button"
                class="tab-button {{ $activeTab === 'pressReleases' ? 'active' : '' }}">
                Press Release
                <span class="tab-count">{{ $pressReleaseCount }}</span>
            </button>
            <button wire:click.prevent="$set('activeTab', 'mitra')" type="button"
                class="tab-button {{ $activeTab === 'mitra' ? 'active' : '' }}">Mitra</button>
            <button wire:click.prevent="$set('activeTab', 'survey')" type="button"
                class="tab-button {{ $activeTab === 'survey' ? 'active' : '' }}">Kuisioner Kepuasan</button>
        </div>
    </div>

    @if ($activeTab === 'caseStudies')
        <div class="cs-filter-bar">
            <div class="cs-filter-fields">
                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="csYearSelect">
                        <i data-lucide="calendar" class="cs-icon"></i>
                        <span>Tahun:</span>
                    </label>
                    <select id="csYearSelect" wire:model.live="caseStudyYear" class="cs-filter-select">
                        <option value="">Semua Tahun</option>
                        @foreach ($caseStudyYears as $yr)
                            <option value="{{ $yr }}">{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="csDateFrom">
                        <i data-lucide="calendar-days" class="cs-icon"></i>
                        <span>Dari Tanggal:</span>
                    </label>
                    <input type="date" id="csDateFrom" wire:model.live="caseStudyDateFrom" class="cs-filter-date">
                </div>

                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="csDateTo">
                        <i data-lucide="calendar-days" class="cs-icon"></i>
                        <span>Sampai Tanggal:</span>
                    </label>
                    <input type="date" id="csDateTo" wire:model.live="caseStudyDateTo" class="cs-filter-date">
                </div>
            </div>

            @if (!empty($caseStudyYear) || !empty($caseStudyDateFrom) || !empty($caseStudyDateTo))
                <button type="button" wire:click="resetCaseStudyFilters" class="cs-btn-reset" title="Reset Filter">
                    <i data-lucide="rotate-ccw" class="cs-icon"></i>
                    <span>Reset Filter</span>
                </button>
            @endif
        </div>

        <div class="grid-container">
            @forelse($caseStudies as $study)
                <div class="glass-card">
                    <div class="card-header">
                        <span class="badge {{ $study->jenis === 'Dalam Negeri' ? 'badge-dn' : 'badge-ln' }}">
                            <i data-lucide="{{ $study->jenis === 'Dalam Negeri' ? 'building-2' : 'globe-2' }}"
                                class="icon-sm"></i>
                            {{ $study->jenis }}
                        </span>
                        <span
                            class="date">{{ $study->tanggal_awal ? $study->tanggal_awal->format('d F Y') : '-' }}</span>
                    </div>

                    <h3 class="title">{{ $study->judul }}</h3>

                    <div class="mitra-info">
                        <i data-lucide="briefcase" class="icon-md text-muted"></i>
                        <div>
                            <p class="mitra-name">{{ $study->public_mitra_name }}</p>
                            <p class="mitra-country">
                                {{ $study->jenis === 'Luar Negeri' ? $study->mitra->negara->nama_negara ?? '-' : 'Indonesia' }}
                            </p>
                        </div>
                    </div>

                    @if ($study->link_dokumen)
                        <div class="card-footer">
                            @php
                                $path = is_array($study->link_dokumen)
                                    ? array_values($study->link_dokumen)[0]
                                    : $study->link_dokumen;
                            @endphp
                            <a href="{{ route('view-dokumen', ['path' => $path, 'id' => $study->id]) }}"
                                target="_blank" class="btn-primary">
                                <i data-lucide="file-text" class="icon-sm"></i>
                                Lihat Dokumen
                            </a>
                        </div>
                    @endif
                </div>
            @empty
                <div class="empty-state">
                    <i data-lucide="folder-search" class="empty-icon"></i>
                    <p>Belum ada pelaporan Case Study yang diselesaikan.</p>
                </div>
            @endforelse
        </div>
    @elseif($activeTab === 'pressReleases')
        <div class="cs-filter-bar">
            <div class="cs-filter-fields">
                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="prYearSelect">
                        <i data-lucide="calendar" class="cs-icon"></i>
                        <span>Tahun:</span>
                    </label>
                    <select id="prYearSelect" wire:model.live="pressReleaseYear" class="cs-filter-select">
                        <option value="">Semua Tahun</option>
                        @foreach ($pressReleaseYears as $yr)
                            <option value="{{ $yr }}">{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="prDateFrom">
                        <i data-lucide="calendar-days" class="cs-icon"></i>
                        <span>Dari Tanggal:</span>
                    </label>
                    <input type="date" id="prDateFrom" wire:model.live="pressReleaseDateFrom" class="cs-filter-date">
                </div>

                <div class="cs-filter-group">
                    <label class="cs-filter-label" for="prDateTo">
                        <i data-lucide="calendar-days" class="cs-icon"></i>
                        <span>Sampai Tanggal:</span>
                    </label>
                    <input type="date" id="prDateTo" wire:model.live="pressReleaseDateTo"
                        class="cs-filter-date">
                </div>
            </div>

            @if (!empty($pressReleaseYear) || !empty($pressReleaseDateFrom) || !empty($pressReleaseDateTo))
                <button type="button" wire:click="resetPressReleaseFilters" class="cs-btn-reset"
                    title="Reset Filter">
                    <i data-lucide="rotate-ccw" class="cs-icon"></i>
                    <span>Reset Filter</span>
                </button>
            @endif
        </div>

        <div class="grid-container">
            @forelse($pressReleases as $press)
                <div class="glass-card">
                    <div class="card-header">
                        <span
                            class="badge {{ ($press->jenis ?? 'Dalam Negeri') === 'Dalam Negeri' ? 'badge-dn' : 'badge-ln' }}">
                            <i data-lucide="{{ ($press->jenis ?? 'Dalam Negeri') === 'Dalam Negeri' ? 'building-2' : 'globe-2' }}"
                                class="icon-sm"></i>
                            {{ $press->jenis ?? 'Dalam Negeri' }}
                        </span>
                        <span
                            class="date">{{ $press->tanggal_awal ? $press->tanggal_awal->format('d F Y') : '-' }}</span>
                    </div>

                    <h3 class="title">{{ $press->judul }}</h3>

                    <div class="mitra-info">
                        <i data-lucide="newspaper" class="icon-md text-muted"></i>
                        <div>
                            <p class="mitra-name">
                                {{ $press->mitra?->nama_mitra ? $press->public_mitra_name : 'Publikasi / Media Eksternal' }}
                            </p>
                            <p class="mitra-country">
                                {{ $press->mitra ? ($press->jenis === 'Luar Negeri' ? $press->mitra->negara->nama_negara ?? '-' : 'Indonesia') : 'Berita / Publikasi' }}
                            </p>
                        </div>
                    </div>

                    @php
                        $rawPressLink = is_array($press->link_dokumen)
                            ? array_values($press->link_dokumen)[0]
                            : $press->link_dokumen;
                        $targetUrl = null;
                        if (!empty($rawPressLink) && $rawPressLink !== '-') {
                            $targetUrl = trim((string) $rawPressLink);
                            if (!str_starts_with($targetUrl, 'http://') && !str_starts_with($targetUrl, 'https://')) {
                                $targetUrl = 'https://' . $targetUrl;
                            }
                        }
                    @endphp

                    @if (!empty($targetUrl))
                        <div class="card-footer">
                            <a href="{{ $targetUrl }}" target="_blank" rel="noopener noreferrer"
                                class="btn-primary"
                                style="background: linear-gradient(135deg, #059669 0%, #10b981 100%);">
                                <i data-lucide="external-link" class="icon-sm"></i>
                                Buka Tautan Berita
                            </a>
                        </div>
                    @endif
                </div>
            @empty
                <div class="empty-state">
                    <i data-lucide="newspaper" class="empty-icon"></i>
                    <p>Belum ada publikasi Press Release yang diselesaikan.</p>
                </div>
            @endforelse
        </div>
    @elseif($activeTab === 'mitra')
        @php
            // $showContactColumns sudah dihitung di render() berdasarkan role + toggle.
            $totalColumns = $showContactColumns ? 7 : 4;

            $activeMitraFilterCount =
                (int) ($mitraStatus !== 'AKTIF') +
                (int) ($mitraCakupan !== '') +
                (int) ($mitraKategori !== '') +
                (int) ($mitraNegara !== '') +
                (int) ($mitraJurusans !== []) +
                (int) ($mitraProdis !== []);

            $activeChips = [];
            if ($mitraStatus !== 'AKTIF') {
                $activeChips[] = [
                    'key' => 'status',
                    'label' => 'Status: ' . $mitraStatus,
                    'setProp' => 'mitraStatus',
                    'setVal' => "'AKTIF'",
                ];
            }
            if ($mitraCakupan !== '') {
                $label = $mitraCakupan === 'dalam_negeri' ? 'Dalam Negeri' : 'Luar Negeri';
                $activeChips[] = [
                    'key' => 'cakupan',
                    'label' => 'Cakupan: ' . $label,
                    'setProp' => 'mitraCakupan',
                    'setVal' => "''",
                ];
            }
            if ($mitraKategori !== '') {
                $label = $mitraKategoriOptions[$mitraKategori] ?? $mitraKategori;
                $activeChips[] = [
                    'key' => 'kategori',
                    'label' => 'Kategori: ' . $label,
                    'setProp' => 'mitraKategori',
                    'setVal' => "''",
                ];
            }
            if ($mitraNegara !== '') {
                $label = $mitraNegaraOptions[$mitraNegara] ?? $mitraNegara;
                $activeChips[] = [
                    'key' => 'negara',
                    'label' => 'Negara: ' . $label,
                    'setProp' => 'mitraNegara',
                    'setVal' => "''",
                ];
            }
            if ($mitraJurusans !== []) {
                $names = array_map(fn($id) => $mitraJurusanOptions[$id] ?? $id, $mitraJurusans);
                $activeChips[] = [
                    'key' => 'jurusan',
                    'label' => 'Jurusan: ' . implode(', ', $names),
                    'setProp' => 'mitraJurusans',
                    'setVal' => '[]',
                ];
            }
            if ($mitraProdis !== []) {
                $names = array_map(fn($id) => $mitraProdiOptions[$id] ?? $id, $mitraProdis);
                $activeChips[] = [
                    'key' => 'prodi',
                    'label' => 'Prodi: ' . implode(', ', $names),
                    'setProp' => 'mitraProdis',
                    'setVal' => '[]',
                ];
            }

            $hasAdvanced = count($mitraJurusans) > 0 || count($mitraProdis) > 0;
        @endphp

        @if ($isAdminPanel && session()->has('success'))
            <div class="admin-status-notice" role="status"
                wire:key="admin-status-notice-{{ \Illuminate\Support\Str::uuid() }}">
                <div class="admin-status-notice-text">
                    <svg class="admin-status-notice-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd"
                            d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z"
                            clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" class="admin-status-notice-close"
                    onclick="this.closest('.admin-status-notice')?.remove()" aria-label="Tutup pemberitahuan">
                    &times;
                </button>
            </div>
        @endif

        <div class="table-container" wire:key="tab-mitra" x-data="{ advanced: {{ $hasAdvanced ? 'true' : 'false' }} }">
            <div class="table-toolbar mitra-top-toolbar">
                <div class="search-box">
                    <i data-lucide="search" class="search-icon"></i>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama mitra..."
                        class="search-input">
                </div>

                <div class="mitra-toolbar-right">
                    @if ($isAdminPanel)
                        <div class="admin-contact-group" title="Atur visibilitas kolom Telepon, Email, dan Alamat">
                            <span class="admin-contact-group-label">Kontak:</span>
                            <label class="admin-contact-pill" for="showContactForMahasiswa">
                                <input type="checkbox" id="showContactForMahasiswa"
                                    wire:model.live="showContactForMahasiswa" wire:loading.attr="disabled">
                                <span>Mahasiswa</span>
                            </label>
                            <label class="admin-contact-pill" for="showContactForDosen">
                                <input type="checkbox" id="showContactForDosen" wire:model.live="showContactForDosen"
                                    wire:loading.attr="disabled">
                                <span>Dosen</span>
                            </label>
                        </div>
                    @endif

                    @if ($activeMitraFilterCount > 0)
                        <button type="button" wire:click="resetMitraFilters" class="btn-filter-reset">
                            <i data-lucide="rotate-ccw" class="cs-icon"></i>
                            <span>Reset</span>
                        </button>
                    @endif

                    <button type="button" @click="advanced = !advanced" class="btn-filter-advanced"
                        :class="advanced ? 'is-open' : ''">
                        <i data-lucide="sliders-horizontal" class="cs-icon"></i>
                        <span>Jurusan &amp; Prodi</span>
                        @if (count($mitraJurusans) + count($mitraProdis) > 0)
                            <span class="mitra-active-badge">{{ count($mitraJurusans) + count($mitraProdis) }}</span>
                        @endif
                        <i data-lucide="chevron-down" class="cs-icon chevron-icon"
                            :class="advanced ? 'rotate' : ''"></i>
                    </button>
                </div>
            </div>

            <div class="mitra-filter-strip">
                <div class="mitra-filter-grid">
                    <div class="mitra-filter-field">
                        <label class="mitra-filter-label" for="mitraStatusSelect">Status</label>
                        <select id="mitraStatusSelect" wire:model.live="mitraStatus">
                            <option value="AKTIF">Aktif</option>
                            <option value="BERAKHIR">Berakhir</option>
                        </select>
                    </div>

                    <div class="mitra-filter-field">
                        <label class="mitra-filter-label" for="mitraCakupanSelect">Cakupan</label>
                        <select id="mitraCakupanSelect" wire:model.live="mitraCakupan">
                            <option value="">Dalam &amp; Luar Negeri</option>
                            <option value="dalam_negeri">Dalam Negeri</option>
                            <option value="luar_negeri">Luar Negeri</option>
                        </select>
                    </div>

                    <div class="mitra-filter-field">
                        <label class="mitra-filter-label" for="mitraKategoriSelect">Kategori</label>
                        <select id="mitraKategoriSelect" wire:model.live="mitraKategori">
                            <option value="">Semua Kategori</option>
                            @foreach ($mitraKategoriOptions as $id => $kategori)
                                <option value="{{ $id }}">{{ $kategori }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($mitraCakupan !== 'dalam_negeri')
                        <div class="mitra-filter-field">
                            <label class="mitra-filter-label" for="mitraNegaraSelect">Negara</label>
                            <select id="mitraNegaraSelect" wire:model.live="mitraNegara">
                                <option value="">Semua Negara</option>
                                @foreach ($mitraNegaraOptions as $id => $negara)
                                    <option value="{{ $id }}">{{ $negara }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="mitra-filter-advanced" x-show="advanced" x-transition.opacity.duration.200ms x-cloak>
                    <div class="mitra-filter-field">
                        <label class="mitra-filter-label">Jurusan</label>
                        <div class="checkbox-grid">
                            @forelse($mitraJurusanOptions as $id => $jurusan)
                                <label class="checkbox-chip">
                                    <input type="checkbox" wire:model.live="mitraJurusans"
                                        value="{{ $id }}">
                                    <span>{{ $jurusan }}</span>
                                </label>
                            @empty
                                <span class="checkbox-empty">Tidak ada data jurusan.</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="mitra-filter-field">
                        <label class="mitra-filter-label">Program Studi</label>
                        <div class="checkbox-grid">
                            @forelse($mitraProdiOptions as $id => $prodi)
                                <label class="checkbox-chip">
                                    <input type="checkbox" wire:model.live="mitraProdis"
                                        value="{{ $id }}">
                                    <span>{{ $prodi }}</span>
                                </label>
                            @empty
                                <span class="checkbox-empty">Pilih jurusan terlebih dahulu.</span>
                            @endforelse
                        </div>
                    </div>
                </div>

                @if ($activeMitraFilterCount > 0)
                    <div class="mitra-filter-chips">
                        @foreach ($activeChips as $chip)
                            <span class="filter-chip">
                                <span>{{ $chip['label'] }}</span>
                                <button type="button"
                                    wire:click="$set('{{ $chip['setProp'] }}', {{ $chip['setVal'] }})"
                                    title="Hapus filter">
                                    <i data-lucide="x"></i>
                                </button>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="table-scroll">
                <table class="glass-table">
                    <thead>
                        <tr>
                            <th aria-sort="{{ $mitraSortBy === 'nama_mitra' ? ($mitraSortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <button type="button" wire:click="sortMitraBy('nama_mitra')"
                                    class="table-sort-btn {{ $mitraSortBy === 'nama_mitra' ? 'is-active' : '' }}">
                                    <span>Nama Mitra</span>
                                    <svg class="sort-icon" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                        @if ($mitraSortBy === 'nama_mitra' && $mitraSortDir === 'asc')
                                            <path d="M8 4l3.5 4.5h-7L8 4z" />
                                        @elseif ($mitraSortBy === 'nama_mitra' && $mitraSortDir === 'desc')
                                            <path d="M8 12L4.5 7.5h7L8 12z" />
                                        @else
                                            <path d="M8 3.5l3 3.5H5l3-3.5zm0 9l-3-3.5h6l-3 3.5z" opacity="0.5" />
                                        @endif
                                    </svg>
                                </button>
                            </th>
                            <th aria-sort="{{ $mitraSortBy === 'negara' ? ($mitraSortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <button type="button" wire:click="sortMitraBy('negara')"
                                    class="table-sort-btn {{ $mitraSortBy === 'negara' ? 'is-active' : '' }}">
                                    <span>Negara</span>
                                    <svg class="sort-icon" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                        @if ($mitraSortBy === 'negara' && $mitraSortDir === 'asc')
                                            <path d="M8 4l3.5 4.5h-7L8 4z" />
                                        @elseif ($mitraSortBy === 'negara' && $mitraSortDir === 'desc')
                                            <path d="M8 12L4.5 7.5h7L8 12z" />
                                        @else
                                            <path d="M8 3.5l3 3.5H5l3-3.5zm0 9l-3-3.5h6l-3 3.5z" opacity="0.5" />
                                        @endif
                                    </svg>
                                </button>
                            </th>
                            <th>Kategori</th>
                            <th aria-sort="{{ $mitraSortBy === 'qs_rank' ? ($mitraSortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <button type="button" wire:click="sortMitraBy('qs_rank')"
                                    class="table-sort-btn {{ $mitraSortBy === 'qs_rank' ? 'is-active' : '' }}">
                                    <span>QS Rank</span>
                                    <svg class="sort-icon" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                        @if ($mitraSortBy === 'qs_rank' && $mitraSortDir === 'asc')
                                            <path d="M8 4l3.5 4.5h-7L8 4z" />
                                        @elseif ($mitraSortBy === 'qs_rank' && $mitraSortDir === 'desc')
                                            <path d="M8 12L4.5 7.5h7L8 12z" />
                                        @else
                                            <path d="M8 3.5l3 3.5H5l3-3.5zm0 9l-3-3.5h6l-3 3.5z" opacity="0.5" />
                                        @endif
                                    </svg>
                                </button>
                            </th>
                            @if ($showContactColumns)
                                <th>Telepon</th>
                                <th>Email</th>
                                <th>Alamat</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($mitras as $mitra)
                            <tr>
                                <td>
                                    <span class="mitra-name-text">{{ $mitra->nama_mitra_display }}</span>
                                </td>
                                <td>
                                    {{ $mitra->negara ? $mitra->negara->nama_negara : 'Indonesia' }}
                                </td>
                                <td>
                                    @if ($mitra->kategori)
                                        <span class="badge badge-kategori">{{ $mitra->kategori->kategori }}</span>
                                    @else
                                        <span class="text-empty">—</span>
                                    @endif
                                </td>
                                <td class="col-qs-rank">
                                    {{ $mitra->qs_rank ? '#' . $mitra->qs_rank : '—' }}
                                </td>

                                @if ($showContactColumns)
                                    <td class="col-telepon {{ $isAdminPanel && !$mitra->tampilkan_telepon ? 'contact-hidden' : '' }}"
                                        @if ($isAdminPanel && !$mitra->tampilkan_telepon) title="Disembunyikan dari tampilan publik" @endif>
                                        @if ($mitra->telepon)
                                            {{ $mitra->telepon }}
                                        @else
                                            <span class="text-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="col-email {{ $isAdminPanel && !$mitra->tampilkan_email ? 'contact-hidden' : '' }}"
                                        @if ($isAdminPanel && !$mitra->tampilkan_email) title="Disembunyikan dari tampilan publik" @endif>
                                        @if ($mitra->email)
                                            <a href="mailto:{{ $mitra->email }}"
                                                class="mitra-email-link">{{ $mitra->email }}</a>
                                        @else
                                            <span class="text-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="col-alamat {{ $isAdminPanel && !$mitra->tampilkan_alamat ? 'contact-hidden' : '' }}"
                                        @if ($isAdminPanel && !$mitra->tampilkan_alamat) title="Disembunyikan dari tampilan publik" @endif>
                                        @if ($mitra->alamat)
                                            {{ $mitra->alamat }}
                                        @else
                                            <span class="text-empty">—</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $totalColumns }}" class="text-center py-8">
                                    <div class="empty-state-small">
                                        <i data-lucide="users" class="empty-icon-small"></i>
                                        <p>{{ $search !== '' || $activeMitraFilterCount > 0 ? 'Tidak ada mitra yang sesuai dengan pencarian atau filter.' : 'Belum ada data Mitra.' }}
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($mitras->hasPages())
                <div class="pagination-container">
                    {{ $mitras->links() }}
                </div>
            @elseif ($mitras->total() > 0)
                <div class="table-count-footer">
                    Menampilkan {{ $mitras->total() }} mitra
                </div>
            @endif
        </div>
    @elseif($activeTab === 'survey')
        <div class="panel-content">
            <div class="survey-card">
                <div class="survey-header">
                    <div>
                        <p class="eyebrow">Kuisioner Kepuasan</p>
                        <h3>Bagikan pengalaman Anda dengan SIMKERMA</h3>
                        <p>Isi kuisioner berikut agar kami dapat meningkatkan layanan dan kemudahan penggunaan platform.
                        </p>
                        <p class="survey-note">Masukkan nomor MOU/PKS/IA yang sudah Anda miliki untuk membuka formulir.
                            Jika nomor valid, institusi/mitra akan terisi otomatis.</p>
                        <p class="survey-note-small">Pastikan nomor dokumen benar agar pengisian valid dan hanya pihak
                            yang terverifikasi dapat mengirimkan kuisioner.</p>
                    </div>
                </div>

                @if (session()->has('success'))
                    <div class="alert-success">
                        {{ session('success') }}
                    </div>
                @endif

                <form wire:submit.prevent="submitSurvey" class="survey-form">
                    <div class="field-grid">
                        <label>
                            <span>Nama</span>
                            <input type="text" wire:model.defer="surveyNama" placeholder="Nama lengkap" />
                            @error('surveyNama')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                        <label>
                            <span>Jabatan</span>
                            <input type="text" wire:model.defer="surveyJabatan" placeholder="Jabatan Anda" />
                            @error('surveyJabatan')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                        <label>
                            <span>Institusi / Afiliasi</span>
                            <input type="text" wire:model.defer="surveyInstansi"
                                placeholder="Instansi akan terisi otomatis setelah nomor MOU/PKS/IA valid" />
                            @error('surveyInstansi')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                        <label>
                            <span>Nomor MOU/PKS/IA</span>
                            <input type="text" wire:model="surveyNomorDokumen"
                                placeholder="Contoh: MOU-123/2026 atau PKS/456" />
                            <span class="field-note">Masukkan nomor dokumen</span>
                            @error('surveyNomorDokumen')
                                <span class="field-error">{{ $message }}</span>
                            @enderror

                            @if (!empty($suggestions))
                                <ul class="suggestions">
                                    @foreach ($suggestions as $s)
                                        <li>
                                            <button type="button"
                                                wire:click.prevent="selectSuggestion('{{ $s['nomor'] }}')">{{ $s['nomor'] }}
                                                — {{ $s['mitra'] ?? '-' }}</button>
                                        </li>
                                    @endforeach
                                </ul>
                            @elseif($surveyNomorDokumen)
                                <span class="field-note">Tidak ada hasil.</span>
                            @endif
                        </label>
                        <label>
                            <span>Alamat email</span>
                            <input type="email" wire:model.defer="surveyEmail" placeholder="Alamat email" />
                            @error('surveyEmail')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                        <label>
                            <span>Nomor telepon</span>
                            <input type="text" wire:model.defer="surveyTelepon" placeholder="Nomor telepon" />
                            @error('surveyTelepon')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <p class="rating-instruction">Silakan pilih bintang yang sesuai. Nilai 1 = Sangat Tidak Setuju,
                        nilai 5 = Sangat Setuju.</p>

                    <fieldset class="field-block">
                        <legend class="field-label">Polinema mudah dan cepat dalam berkomunikasi serta merespons
                            kebutuhan kami.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyKomunikasi-{{ $i }}"
                                    name="surveyKomunikasi" value="{{ $i }}"
                                    wire:model="surveyKomunikasi" />
                                <label class="star-label" for="surveyKomunikasi-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKomunikasi')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Polinema memproses naskah kerja sama dengan cepat.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyProses-{{ $i }}"
                                    name="surveyProses" value="{{ $i }}" wire:model="surveyProses" />
                                <label class="star-label" for="surveyProses-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyProses')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Polinema memberikan bantuan kepada kami dengan baik saat
                            dibutuhkan.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyBantuan-{{ $i }}"
                                    name="surveyBantuan" value="{{ $i }}" wire:model="surveyBantuan" />
                                <label class="star-label" for="surveyBantuan-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyBantuan')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">SDM Polinema memiliki kapasitas dan profesionalisme yang baik dalam
                            memberikan pelayanan prima.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveySdmProfesionalisme-{{ $i }}" name="surveySdmProfesionalisme"
                                    value="{{ $i }}" wire:model="surveySdmProfesionalisme" />
                                <label class="star-label"
                                    for="surveySdmProfesionalisme-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveySdmProfesionalisme')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kerja sama ini sesuai dengan harapan kami.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyHarapan-{{ $i }}"
                                    name="surveyHarapan" value="{{ $i }}" wire:model="surveyHarapan" />
                                <label class="star-label" for="surveyHarapan-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyHarapan')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Mitra mendapatkan manfaat dari kerja sama ini.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyManfaat-{{ $i }}"
                                    name="surveyManfaat" value="{{ $i }}" wire:model="surveyManfaat" />
                                <label class="star-label" for="surveyManfaat-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyManfaat')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kami akan kembali ke Polinema di masa mendatang untuk kerja sama
                            atau acara lain.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyKembali-{{ $i }}"
                                    name="surveyKembali" value="{{ $i }}" wire:model="surveyKembali" />
                                <label class="star-label" for="surveyKembali-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKembali')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kerja sama telah diimplementasikan dalam aktivitas yang sesuai
                            dengan MoU yang disepakati bersama.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyImplementasi-{{ $i }}" name="surveyImplementasi"
                                    value="{{ $i }}" wire:model="surveyImplementasi" />
                                <label class="star-label" for="surveyImplementasi-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyImplementasi')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Laporan kegiatan kerja sama telah dibuat dan dikomunikasikan dengan
                            baik antara Polinema dan kami.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyLaporan-{{ $i }}"
                                    name="surveyLaporan" value="{{ $i }}" wire:model="surveyLaporan" />
                                <label class="star-label" for="surveyLaporan-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyLaporan')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <div class="field-block">
                        <label>
                            <span>Apakah terdapat alumni Polinema yang bekerja di instansi/perusahaan Anda?</span>
                            <select wire:model.defer="surveyAlumniAda">
                                <option value="">Pilih jawaban</option>
                                <option value="Ya">Ya</option>
                                <option value="Tidak">Tidak</option>
                            </select>
                            @error('surveyAlumniAda')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <fieldset class="field-block">
                        <legend class="field-label">Etika (Ethics) – Alumni Polinema memiliki etika kerja yang baik dan
                            sesuai di lingkungan kerja.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyEtika-{{ $i }}"
                                    name="surveyEtika" value="{{ $i }}" wire:model="surveyEtika" />
                                <label class="star-label" for="surveyEtika-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyEtika')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kepemimpinan (Leadership) – Alumni Polinema menunjukkan jiwa
                            kepemimpinan yang kuat dalam pekerjaan.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyKepemimpinan-{{ $i }}" name="surveyKepemimpinan"
                                    value="{{ $i }}" wire:model="surveyKepemimpinan" />
                                <label class="star-label" for="surveyKepemimpinan-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKepemimpinan')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Etos Kerja (Work Ethic) – Alumni Polinema menunjukkan etos kerja
                            yang kuat di lingkungan kerja.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio" id="surveyEtosKerja-{{ $i }}"
                                    name="surveyEtosKerja" value="{{ $i }}"
                                    wire:model="surveyEtosKerja" />
                                <label class="star-label" for="surveyEtosKerja-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyEtosKerja')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kemampuan Berkomunikasi (Communication Skill) – Alumni Polinema
                            berkomunikasi dengan baik dan efektif.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyKomunikasiAlumni-{{ $i }}" name="surveyKomunikasiAlumni"
                                    value="{{ $i }}" wire:model="surveyKomunikasiAlumni" />
                                <label class="star-label" for="surveyKomunikasiAlumni-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKomunikasiAlumni')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kerjasama Tim (Teamwork) – Alumni Polinema mampu bekerja dalam tim
                            dengan baik.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyKerjasamaTim-{{ $i }}" name="surveyKerjasamaTim"
                                    value="{{ $i }}" wire:model="surveyKerjasamaTim" />
                                <label class="star-label" for="surveyKerjasamaTim-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKerjasamaTim')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Keahlian Bidang Ilmu (Technical Skill) – Alumni Polinema memiliki
                            kemampuan teknis yang sesuai bidang ilmu.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyKeahlianBidangIlmu-{{ $i }}"
                                    name="surveyKeahlianBidangIlmu" value="{{ $i }}"
                                    wire:model="surveyKeahlianBidangIlmu" />
                                <label class="star-label"
                                    for="surveyKeahlianBidangIlmu-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKeahlianBidangIlmu')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Keahlian Bidang Ilmu (Technical Skill) – Alumni Polinema menerapkan
                            kemampuan teknis sesuai bidang ilmu kuliah dalam pekerjaan.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyKeahlianBidangIlmuTerapan-{{ $i }}"
                                    name="surveyKeahlianBidangIlmuTerapan" value="{{ $i }}"
                                    wire:model="surveyKeahlianBidangIlmuTerapan" />
                                <label class="star-label"
                                    for="surveyKeahlianBidangIlmuTerapan-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyKeahlianBidangIlmuTerapan')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Kemampuan Berbahasa Asing (Foreign Language Skill Ability) – Alumni
                            Polinema memiliki keterampilan berbahasa asing yang baik untuk menunjang pekerjaan.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyBahasaAsing-{{ $i }}" name="surveyBahasaAsing"
                                    value="{{ $i }}" wire:model="surveyBahasaAsing" />
                                <label class="star-label" for="surveyBahasaAsing-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyBahasaAsing')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Penggunaan Teknologi Informasi (Information Technology Skill
                            Ability) – Alumni Polinema menggunakan teknologi informasi dengan baik untuk menunjang
                            pekerjaan.</legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyTeknologiInformasi-{{ $i }}"
                                    name="surveyTeknologiInformasi" value="{{ $i }}"
                                    wire:model="surveyTeknologiInformasi" />
                                <label class="star-label"
                                    for="surveyTeknologiInformasi-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyTeknologiInformasi')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <fieldset class="field-block">
                        <legend class="field-label">Pengembangan Diri (Self-Development) – Alumni Polinema selalu
                            melakukan pengembangan diri dan menerapkannya untuk meningkatkan kualitas pekerjaan.
                        </legend>
                        <div class="rating-group">
                            @for ($i = 5; $i >= 1; $i--)
                                <input class="rating-input" type="radio"
                                    id="surveyPengembanganDiri-{{ $i }}" name="surveyPengembanganDiri"
                                    value="{{ $i }}" wire:model="surveyPengembanganDiri" />
                                <label class="star-label" for="surveyPengembanganDiri-{{ $i }}">★</label>
                            @endfor
                        </div>
                        @error('surveyPengembanganDiri')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </fieldset>

                    <div class="field-block">
                        <label>
                            <span>Saran untuk meningkatkan kerja sama Polinema</span>
                            <textarea wire:model.defer="surveySaranKerjasama" rows="4"
                                placeholder="Tulis saran Anda untuk pengembangan kerja sama Polinema..."></textarea>
                            @error('surveySaranKerjasama')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <div class="field-block">
                        <label>
                            <span>Saran untuk meningkatkan kualitas alumni Polinema</span>
                            <textarea wire:model.defer="surveySaranAlumni" rows="4"
                                placeholder="Tulis saran Anda untuk peningkatan kualitas alumni Polinema..."></textarea>
                            @error('surveySaranAlumni')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <div class="field-block">
                        <label>
                            <span>Alumni Polinema yang bekerja di instansi/perusahaan Anda berasal dari program
                                studi</span>
                            <select wire:model.defer="surveyProgramStudiAlumni">
                                <option value="">Pilih program studi</option>
                                @foreach ($programStudiOptions as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @error('surveyProgramStudiAlumni')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <button type="submit" class="btn-submit" wire:loading.attr="disabled"
                        wire:target="submitSurvey">
                        <span wire:loading> Mengirim... </span>
                        <span wire:loading.remove> Kirim Kuisioner </span>
                    </button>
                </form>
            </div>
        </div>
    @endif

    <style>
        .header-section {
            text-align: center;
            margin-bottom: 2rem;
        }

        .header-section h2 {
            font-size: 2.5rem;
            font-weight: 700;
            letter-spacing: -1px;
            color: var(--text-main);
            margin-bottom: 0.5rem;
        }

        .header-section p {
            font-size: 1.1rem;
            color: var(--text-muted);
            max-width: 600px;
            margin: 0 auto;
        }

        .tabbed-panel {
            margin-bottom: 2rem;
            display: flex;
            justify-content: center;
        }

        .tab-list {
            display: inline-flex;
            gap: 0.5rem;
            background: rgba(255, 255, 255, 0.65);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(203, 213, 225, 0.7);
            border-radius: 999px;
            padding: 0.5rem;
        }

        .tab-button {
            border: none;
            background: transparent;
            color: #475569;
            padding: 0.8rem 1.4rem;
            border-radius: 999px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .tab-button.active {
            background: var(--primary);
            color: white;
            box-shadow: 0 12px 30px rgba(37, 99, 235, 0.18);
        }

        .panel-content {
            display: grid;
            gap: 1.5rem;
        }

        .tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.5rem;
            height: 1.5rem;
            padding: 0 0.4rem;
            margin-left: 0.4rem;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.15);
            color: inherit;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .tab-button.active .tab-count {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }

        .info-card,
        .survey-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            padding: 2rem;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .info-card h3 {
            margin-bottom: 0.75rem;
            font-size: 1.5rem;
            color: var(--text-main);
        }

        .info-card p {
            color: var(--text-muted);
            line-height: 1.8;
        }

        .survey-header {
            margin-bottom: 1.75rem;
        }

        .eyebrow {
            font-size: 0.8rem;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #2563eb;
            margin-bottom: 0.75rem;
            display: inline-block;
        }

        .survey-header h3 {
            font-size: 2rem;
            margin-bottom: 0.75rem;
            color: var(--text-main);
        }

        .survey-header p {
            color: var(--text-muted);
            line-height: 1.8;
        }

        .survey-note {
            font-size: 0.95rem;
            color: #475569;
            margin-top: 0.75rem;
        }

        .survey-note-small {
            font-size: 0.9rem;
            color: #64748b;
            margin-top: 0.3rem;
        }

        .field-note {
            display: block;
            color: #475569;
            font-size: 0.88rem;
            margin-top: 0.25rem;
        }

        .suggestions {
            margin: 0.5rem 0 0 0;
            padding: 0.4rem 0;
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .suggestions li button {
            background: transparent;
            border: 1px solid rgba(148, 163, 184, 0.25);
            padding: 0.45rem 0.6rem;
            border-radius: 10px;
            cursor: pointer;
            text-align: left;
            width: 100%;
            color: var(--text-main);
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.25);
            color: #047857;
            padding: 1rem 1.2rem;
            border-radius: 16px;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }

        .admin-status-notice {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.6rem 0.9rem;
            margin-bottom: 0.85rem;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(203, 213, 225, 0.9);
            border-left: 3px solid #16a34a;
            border-radius: 10px;
            color: var(--text-main);
            font-size: 0.85rem;
            font-weight: 500;
        }

        .admin-status-notice-text {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .admin-status-notice-icon {
            width: 16px;
            height: 16px;
            color: #16a34a;
            flex-shrink: 0;
        }

        .admin-status-notice-close {
            background: transparent;
            border: none;
            color: var(--text-muted);
            font-size: 1.1rem;
            line-height: 1;
            padding: 0.1rem 0.3rem;
            border-radius: 6px;
            cursor: pointer;
        }

        .admin-status-notice-close:hover {
            color: var(--text-main);
            background: rgba(148, 163, 184, 0.16);
        }

        .survey-form {
            display: grid;
            gap: 1.5rem;
            max-width: 1040px;
            margin: 0 auto;
            padding: 0.5rem 0;
        }

        .field-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1rem;
        }

        .field-grid label,
        .field-block {
            display: grid;
            gap: 0.55rem;
            padding: 1rem 1.1rem;
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.98);
        }

        .field-grid label {
            min-height: 4.5rem;
        }

        .field-block {
            padding: 1.2rem 1.25rem;
        }

        .field-error {
            display: block;
            margin-top: 0.25rem;
            color: #b91c1c;
            font-size: 0.9rem;
        }

        .btn-submit {
            width: fit-content;
            background: var(--primary);
            color: white;
            border: none;
            padding: 1rem 1.75rem;
            border-radius: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            align-self: flex-start;
            margin-top: 0.5rem;
        }

        .field-label,
        label span {
            font-weight: 600;
            color: var(--text-main);
        }

        input[type="text"],
        input[type="email"],
        select,
        textarea {
            width: 100%;
            border: 1px solid rgba(148, 163, 184, 0.4);
            border-radius: 16px;
            padding: 1rem 1.1rem;
            background: rgba(255, 255, 255, 0.9);
            color: var(--text-main);
            font-size: 0.95rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        select {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
        }

        input[type="text"]:focus,
        input[type="email"]:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: rgba(37, 99, 235, 0.7);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
        }

        textarea {
            min-height: 160px;
            resize: vertical;
        }

        .rating-group {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-start;
            gap: 0.5rem;
            align-items: center;
            margin-top: 0.5rem;
        }

        .rating-input {
            display: none;
        }

        .star-label {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            position: relative;
            width: 2.6rem;
            height: 2.6rem;
            font-size: 2rem;
            color: rgba(148, 163, 184, 0.9);
            transition: color 0.2s ease, transform 0.2s ease;
        }

        .rating-input:checked+.star-label,
        .rating-input:checked+.star-label~.star-label,
        .star-label:hover,
        .star-label:hover~.star-label {
            color: #f59e0b;
            transform: translateY(-2px);
        }

        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 30px rgba(37, 99, 235, 0.18);
        }

        .table-container {
            width: 100%;
            overflow: hidden;
            background: var(--card-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
            animation: fadeIn 0.4s ease-out;
        }

        .table-scroll {
            width: 100%;
            overflow-x: auto;
        }

        .table-toolbar {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            background: rgba(255, 255, 255, 0.5);
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
        }

        .search-box {
            position: relative;
            width: 300px;
            min-width: 0;
            flex: 1;
            max-width: 100%;
        }

        .search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            color: var(--text-muted);
            pointer-events: none;
        }

        .search-box input.search-input {
            width: 100%;
            padding: 0.62rem 1rem 0.62rem 2.75rem;
            border-radius: 99px;
            border: 1px solid #cbd5e1;
            background: white;
            font-size: 0.92rem;
            color: var(--text-main);
            outline: none;
            transition: all 0.2s;
        }

        .search-box input.search-input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .glass-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        .glass-table th {
            background: rgba(248, 250, 252, 0.85);
            padding: 0.8rem 1.15rem;
            font-weight: 600;
            color: var(--text-muted);
            font-size: 0.78rem;
            white-space: nowrap;
            border-bottom: 1px solid var(--card-border);
        }

        .table-sort-btn {
            background: transparent;
            border: none;
            padding: 0;
            margin: 0;
            font: inherit;
            color: inherit;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            cursor: pointer;
            transition: color 0.15s ease;
        }

        .table-sort-btn:hover,
        .table-sort-btn.is-active {
            color: var(--primary);
        }

        .sort-icon {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
        }

        .glass-table td {
            padding: 0.85rem 1.15rem;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
            color: var(--text-main);
            font-size: 0.875rem;
            vertical-align: middle;
        }

        .glass-table tbody tr:last-child td {
            border-bottom: none;
        }

        .glass-table tbody tr:hover td {
            background: rgba(248, 250, 252, 0.7);
        }

        .glass-table td.contact-hidden {
            color: #94a3b8;
            opacity: 0.65;
        }

        .glass-table td.contact-hidden .mitra-email-link {
            color: inherit;
        }

        .mitra-name-text {
            font-weight: 600;
            color: var(--text-main);
        }

        .text-empty {
            color: #94a3b8;
        }

        .col-qs-rank {
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            color: var(--text-muted);
        }

        .col-telepon {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .mitra-email-link {
            color: var(--primary);
            text-decoration: none;
            word-break: break-word;
        }

        .mitra-email-link:hover {
            text-decoration: underline;
        }

        .col-alamat {
            min-width: 180px;
            max-width: 280px;
            line-height: 1.45;
            font-size: 0.84rem;
            color: var(--text-muted);
        }

        .table-count-footer {
            padding: 0.75rem 1.15rem;
            border-top: 1px solid var(--card-border);
            font-size: 0.82rem;
            color: var(--text-muted);
            background: rgba(248, 250, 252, 0.5);
        }

        .badge-kategori {
            background: rgba(59, 130, 246, 0.1);
            color: #2563eb;
            border: 1px solid rgba(59, 130, 246, 0.2);
        }

        .empty-state-small {
            display: flex;
            flex-direction: column;
            align-items: center;
            color: var(--text-muted);
            gap: 8px;
        }

        .empty-icon-small {
            width: 32px;
            height: 32px;
            color: #cbd5e1;
        }

        .font-semibold {
            font-weight: 600;
        }

        .text-center {
            text-align: center;
        }

        .py-8 {
            padding-top: 2rem;
            padding-bottom: 2rem;
        }

        .pagination-container {
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--card-border);
            background: rgba(255, 255, 255, 0.3);
        }

        .pagination-container nav svg {
            width: 1.25rem;
            height: 1.25rem;
        }

        .pagination-container .flex {
            display: flex;
        }

        .pagination-container .items-center {
            align-items: center;
        }

        .pagination-container .justify-between {
            justify-content: space-between;
        }

        .pagination-container .hidden {
            display: none;
        }

        .pagination-container .text-sm {
            font-size: 0.875rem;
        }

        @media (min-width: 640px) {
            .pagination-container .sm\:hidden {
                display: none;
            }

            .pagination-container .sm\:flex {
                display: flex;
            }

            .pagination-container .sm\:flex-1 {
                flex: 1 1 0%;
            }

            .pagination-container .sm\:items-center {
                align-items: center;
            }

            .pagination-container .sm\:justify-between {
                justify-content: space-between;
            }
        }

        .mitra-top-toolbar {
            flex-wrap: wrap;
            gap: 0.85rem;
        }

        .mitra-top-toolbar .search-box {
            max-width: 340px;
            flex: 1 1 240px;
        }

        .mitra-toolbar-right {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
        }

        .admin-contact-group {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            flex-wrap: wrap;
        }

        .admin-contact-group-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-right: 0.1rem;
        }

        .admin-contact-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.44rem 0.72rem;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid rgba(203, 213, 225, 0.9);
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-main);
            cursor: pointer;
            user-select: none;
            white-space: nowrap;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .admin-contact-pill:hover {
            border-color: var(--primary);
            background: white;
        }

        .admin-contact-pill input[type="checkbox"] {
            width: 14px;
            height: 14px;
            accent-color: var(--primary);
            cursor: pointer;
            margin: 0;
        }

        .admin-toolbar-info {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            flex: 1;
            min-width: 240px;
        }

        .admin-shield-icon {
            width: 26px;
            height: 26px;
            color: #4f46e5;
            flex-shrink: 0;
        }

        .admin-toolbar-title {
            font-weight: 700;
            font-size: 0.95rem;
            color: var(--text-main);
            letter-spacing: -0.2px;
        }

        .admin-toolbar-subtitle {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 2px;
            line-height: 1.4;
        }

        .admin-toolbar-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .admin-master-checkbox {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.55rem 0.9rem;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.75);
            border: 1px solid rgba(99, 102, 241, 0.3);
            cursor: pointer;
            user-select: none;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .admin-master-checkbox:hover {
            background: rgba(255, 255, 255, 0.95);
            border-color: rgba(99, 102, 241, 0.55);
        }

        .admin-master-checkbox input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #4f46e5;
            cursor: pointer;
            margin: 0;
        }

        .admin-master-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-main);
            white-space: nowrap;
        }

        .cs-filter-bar {
            background: var(--card-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.25rem;
            flex-wrap: wrap;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
        }

        .cs-filter-fields {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            flex-wrap: wrap;
            flex: 1;
        }

        .cs-filter-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .cs-filter-label {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-muted);
            white-space: nowrap;
        }

        .cs-icon {
            width: 16px;
            height: 16px;
            color: var(--primary);
        }

        .cs-filter-select,
        .cs-filter-date {
            padding: 0.5rem 0.85rem !important;
            border-radius: 10px !important;
            border: 1px solid #cbd5e1 !important;
            background: white !important;
            font-size: 0.9rem !important;
            color: var(--text-main) !important;
            outline: none !important;
            transition: all 0.2s ease !important;
            min-height: unset !important;
            height: 38px;
        }

        .cs-filter-select:focus,
        .cs-filter-date:focus {
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1) !important;
        }

        .cs-filter-multiple {
            height: auto;
            min-width: 180px;
        }

        .cs-filter-multiple-group {
            align-items: flex-start;
        }

        .cs-btn-reset {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.5rem 1rem;
            border-radius: 10px;
            border: 1px solid rgba(239, 68, 68, 0.3);
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .cs-btn-reset:hover {
            background: rgba(239, 68, 68, 0.16);
            border-color: rgba(239, 68, 68, 0.5);
            transform: translateY(-1px);
        }

        .cs-btn-reset .cs-icon {
            color: #dc2626;
        }

        @media (max-width: 768px) {
            .table-toolbar {
                padding: 1rem;
            }

            .cs-filter-bar {
                flex-direction: column;
                align-items: stretch;
            }

            .cs-filter-fields {
                flex-direction: column;
                align-items: stretch;
            }

            .cs-filter-group {
                flex-direction: column;
                align-items: flex-start;
                width: 100%;
            }

            .cs-filter-select,
            .cs-filter-date {
                width: 100% !important;
            }

            .cs-btn-reset {
                justify-content: center;
            }
        }

        /* ================================================================ */
        /* MITRA FILTER STRIP                                               */
        /* ================================================================ */
        .mitra-filter-strip {
            padding: 1rem 1.5rem 1.15rem;
            background: rgba(248, 250, 252, 0.45);
            border-bottom: 1px solid var(--card-border);
        }

        .mitra-active-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            height: 1.25rem;
            padding: 0 0.4rem;
            background: rgba(37, 99, 235, 0.12);
            color: var(--primary);
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
        }

        .btn-filter-reset,
        .btn-filter-advanced {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.46rem 0.85rem;
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.18s ease;
            white-space: nowrap;
            font-family: inherit;
        }

        .btn-filter-reset {
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
            border-color: rgba(239, 68, 68, 0.25);
        }

        .btn-filter-reset:hover {
            background: rgba(239, 68, 68, 0.15);
            border-color: rgba(239, 68, 68, 0.4);
        }

        .btn-filter-reset .cs-icon {
            color: #dc2626;
        }

        .btn-filter-advanced {
            background: white;
            color: var(--text-main);
            border-color: rgba(203, 213, 225, 0.9);
        }

        .btn-filter-advanced:hover,
        .btn-filter-advanced.is-open {
            border-color: var(--primary);
            color: var(--primary);
            background: rgba(37, 99, 235, 0.05);
        }

        .btn-filter-advanced .chevron-icon {
            transition: transform 0.2s ease;
        }

        .btn-filter-advanced .chevron-icon.rotate {
            transform: rotate(180deg);
        }

        .mitra-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.85rem;
        }

        .mitra-filter-field {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
        }

        .mitra-filter-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
        }

        .mitra-filter-field select {
            width: 100%;
            padding: 0.52rem 0.8rem;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: white;
            font-size: 0.86rem;
            color: var(--text-main);
            cursor: pointer;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
            font-family: inherit;
            appearance: auto;
            -webkit-appearance: auto;
            -moz-appearance: auto;
        }

        .mitra-filter-field select:hover {
            border-color: rgba(37, 99, 235, 0.4);
        }

        .mitra-filter-field select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }

        .mitra-filter-advanced {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--card-border);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
        }

        .checkbox-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            max-height: 185px;
            overflow-y: auto;
            padding: 0.65rem;
            background: rgba(255, 255, 255, 0.75);
            border: 1px solid rgba(203, 213, 225, 0.7);
            border-radius: 10px;
        }

        .checkbox-grid::-webkit-scrollbar {
            width: 6px;
        }

        .checkbox-grid::-webkit-scrollbar-track {
            background: transparent;
        }

        .checkbox-grid::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.5);
            border-radius: 3px;
        }

        .checkbox-grid::-webkit-scrollbar-thumb:hover {
            background: rgba(100, 116, 139, 0.7);
        }

        .checkbox-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.32rem 0.68rem;
            border: 1px solid rgba(203, 213, 225, 0.9);
            border-radius: 999px;
            background: white;
            cursor: pointer;
            font-size: 0.8rem;
            color: var(--text-main);
            transition: all 0.15s ease;
            user-select: none;
            line-height: 1.2;
        }

        .checkbox-chip:hover {
            border-color: rgba(37, 99, 235, 0.4);
            background: rgba(37, 99, 235, 0.03);
        }

        .checkbox-chip input[type="checkbox"] {
            width: 13px;
            height: 13px;
            margin: 0;
            cursor: pointer;
            accent-color: var(--primary);
            flex-shrink: 0;
        }

        .checkbox-chip:has(input:checked) {
            background: rgba(37, 99, 235, 0.1);
            border-color: var(--primary);
            color: var(--primary);
            font-weight: 600;
        }

        .checkbox-empty {
            font-size: 0.82rem;
            color: var(--text-muted);
            font-style: italic;
            padding: 0.3rem 0.2rem;
        }

        .mitra-filter-chips {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
            margin-top: 0.85rem;
        }

        .filter-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.26rem 0.45rem 0.26rem 0.68rem;
            background: rgba(37, 99, 235, 0.08);
            color: var(--primary);
            border: 1px solid rgba(37, 99, 235, 0.2);
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            max-width: 100%;
        }

        .filter-chip>span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 260px;
        }

        .filter-chip button {
            background: transparent;
            border: none;
            padding: 0.15rem;
            margin: 0;
            cursor: pointer;
            color: inherit;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            opacity: 0.7;
            transition: opacity 0.15s, background 0.15s;
            border-radius: 999px;
            line-height: 0;
        }

        .filter-chip button:hover {
            opacity: 1;
            background: rgba(37, 99, 235, 0.15);
        }

        .filter-chip button i {
            width: 12px;
            height: 12px;
        }

        [x-cloak] {
            display: none !important;
        }

        @media (max-width: 640px) {
            .mitra-top-toolbar .search-box {
                max-width: 100%;
                flex-basis: 100%;
            }

            .mitra-toolbar-right {
                width: 100%;
                justify-content: flex-start;
            }

            .mitra-filter-strip {
                padding: 0.9rem 1rem 1rem;
            }

            .mitra-filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-chip>span {
                max-width: 160px;
            }
        }

        .grid-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 2rem;
        }

        .glass-card {
            background: var(--card-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .glass-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 30px -10px rgba(0, 0, 0, 0.1);
            border-color: rgba(255, 255, 255, 0.8);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-dn {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .badge-ln {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
            border: 1px solid rgba(245, 158, 11, 0.2);
        }

        .date {
            font-size: 0.875rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        .title {
            font-size: 1.25rem;
            font-weight: 700;
            line-height: 1.4;
            margin-bottom: 1.5rem;
            color: var(--text-main);
            flex: 1;
        }

        .mitra-info {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 1rem;
            background: rgba(248, 250, 252, 0.5);
            border-radius: 12px;
            margin-bottom: 1.5rem;
        }

        .mitra-name {
            font-weight: 600;
            color: var(--text-main);
            font-size: 0.95rem;
            margin-bottom: 2px;
        }

        .mitra-country {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .card-footer {
            margin-top: auto;
        }

        .btn-primary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            background: var(--primary);
            color: white;
            text-decoration: none;
            padding: 0.75rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.95rem;
            transition: background 0.2s;
        }

        .btn-primary:hover {
            background: var(--primary-hover);
        }

        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 4rem 2rem;
            background: var(--card-bg);
            border-radius: 16px;
            border: 1px dashed #cbd5e1;
        }

        .empty-icon {
            width: 48px;
            height: 48px;
            color: #94a3b8;
            margin: 0 auto 1rem;
        }

        .icon-sm {
            width: 14px;
            height: 14px;
        }

        .icon-md {
            width: 20px;
            height: 20px;
        }

        .text-muted {
            color: var(--text-muted);
        }

        .dark .tab-list,
        .dark .table-toolbar {
            background: rgba(15, 23, 42, 0.72);
            border-color: rgba(148, 163, 184, 0.2);
        }

        .dark .tab-button:not(.active),
        .dark .survey-note,
        .dark .field-note {
            color: #cbd5e1;
        }

        .dark .field-grid label,
        .dark .field-block {
            background: rgba(15, 23, 42, 0.65);
            border-color: rgba(148, 163, 184, 0.25);
        }

        .dark input[type="text"],
        .dark input[type="email"],
        .dark input[type="date"],
        .dark select,
        .dark textarea,
        .dark .search-input {
            background-color: #0f172a;
            border-color: #475569;
            color: var(--text-main);
        }

        .dark .cs-filter-select,
        .dark .cs-filter-date {
            background: #0f172a !important;
            border-color: #475569 !important;
            color: var(--text-main) !important;
        }

        .dark .glass-table th {
            background: rgba(30, 41, 59, 0.9);
            color: #94a3b8;
        }

        .dark .table-sort-btn:hover,
        .dark .table-sort-btn.is-active {
            color: #93c5fd;
        }

        .dark .glass-table td {
            border-bottom-color: rgba(71, 85, 105, 0.55);
            color: #e2e8f0;
        }

        .dark .mitra-name-text {
            color: #f8fafc;
        }

        .dark .col-qs-rank,
        .dark .col-alamat {
            color: #94a3b8;
        }

        .dark .mitra-email-link {
            color: #93c5fd;
        }

        .dark .table-count-footer {
            background: rgba(15, 23, 42, 0.45);
            border-color: rgba(71, 85, 105, 0.55);
            color: #94a3b8;
        }

        .dark .glass-table tbody tr:hover td,
        .dark .mitra-info,
        .dark .pagination-container {
            background: rgba(30, 41, 59, 0.65);
        }

        .dark .pagination-container a,
        .dark .pagination-container span {
            background-color: #0f172a;
            border-color: #475569;
            color: #cbd5e1;
        }

        .dark .pagination-container [aria-current="page"] span {
            background-color: var(--primary);
            color: white;
        }

        .dark .badge-kategori {
            color: #93c5fd;
            border-color: rgba(59, 130, 246, 0.35);
        }

        .dark .empty-state {
            border-color: #475569;
        }

        .dark .admin-status-notice {
            background: rgba(15, 23, 42, 0.85);
            border-color: rgba(71, 85, 105, 0.7);
            border-left-color: #22c55e;
            color: #e2e8f0;
        }

        .dark .admin-status-notice-icon {
            color: #4ade80;
        }

        .dark .admin-status-notice-close:hover {
            color: #f8fafc;
            background: rgba(148, 163, 184, 0.2);
        }

        .dark .admin-contact-pill {
            background: #0f172a;
            border-color: #475569;
            color: #e2e8f0;
        }

        .dark .admin-contact-pill:hover {
            border-color: var(--primary);
            background: #1e293b;
        }

        .dark .glass-table td.contact-hidden {
            color: #94a3b8;
        }

        .dark .mitra-filter-strip {
            background: rgba(15, 23, 42, 0.35);
            border-color: rgba(71, 85, 105, 0.55);
        }

        .dark .mitra-filter-advanced {
            border-color: rgba(71, 85, 105, 0.55);
        }

        .dark .mitra-active-badge {
            background: rgba(59, 130, 246, 0.2);
            color: #93c5fd;
        }

        .dark .btn-filter-advanced {
            background: #0f172a;
            color: #e2e8f0;
            border-color: #475569;
        }

        .dark .btn-filter-advanced:hover,
        .dark .btn-filter-advanced.is-open {
            border-color: var(--primary);
            color: #93c5fd;
            background: rgba(37, 99, 235, 0.15);
        }

        .dark .mitra-filter-label {
            color: #94a3b8;
        }

        .dark .mitra-filter-field select {
            background: #0f172a;
            border-color: #475569;
            color: #e2e8f0;
        }

        .dark .checkbox-grid {
            background: rgba(15, 23, 42, 0.5);
            border-color: rgba(71, 85, 105, 0.6);
        }

        .dark .checkbox-chip {
            background: #1e293b;
            border-color: #475569;
            color: #e2e8f0;
        }

        .dark .checkbox-chip:hover {
            border-color: rgba(147, 197, 253, 0.5);
            background: rgba(30, 41, 59, 1);
        }

        .dark .checkbox-chip:has(input:checked) {
            background: rgba(37, 99, 235, 0.25);
            border-color: #60a5fa;
            color: #93c5fd;
        }

        .dark .checkbox-empty {
            color: #64748b;
        }

        .dark .filter-chip {
            background: rgba(37, 99, 235, 0.2);
            color: #93c5fd;
            border-color: rgba(59, 130, 246, 0.4);
        }

        .dark .filter-chip button:hover {
            background: rgba(59, 130, 246, 0.25);
        }
    </style>

    <script>
        document.addEventListener('livewire:navigated', () => {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
        document.addEventListener('livewire:load', () => {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
        document.addEventListener('livewire:update', () => {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
        document.addEventListener('livewire:init', () => {
            Livewire.hook('morph.updated', () => {
                if (typeof lucide !== 'undefined') lucide.createIcons();
            });
        });
    </script>
</div>
