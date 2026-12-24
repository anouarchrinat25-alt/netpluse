<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetPulse — Supervision Réseau Temps Réel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container-fluid px-3 px-md-4 px-xl-5 py-3 py-md-4" style="max-width: 1400px;">

    <!-- Header Responsive -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h1 class="h4 h3-md mb-0 fw-bold">NetPulse — Supervision Réseau</h1>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Live • 10s</span>
            </div>
            <small class="text-muted">Ping ICMP &amp; SNMPv2c • Actualisation automatique</small>
        </div>
        <form action="{{ route('devices.poll') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-dark fw-semibold">
                Scanner maintenant
            </button>
        </form>
    </div>

    <!-- Diagnostic Système (Anti-bug déploiement) -->
    @if(!$snmpEnabled)
        <div class="alert alert-warning border-warning d-flex align-items-center gap-2">
            <strong>Diagnostic :</strong> L'extension PHP <code>snmp</code> est inactive sur cette machine. Le Ping fonctionne normalement, mais CPU/RAM/Uptime resteront à <code>-</code> tant que <code>extension=snmp</code> n'est pas activé.
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Compteurs KPI -->
    <div class="row g-2 g-md-3 mb-4">
        <div class="col-4">
            <div class="card border-0 shadow-sm text-center py-2 py-md-3">
                <div class="small text-muted fw-semibold">Total</div>
                <div class="h4 mb-0 fw-bold" id="stat-total">{{ $devices->count() }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="card border-0 shadow-sm text-center py-2 py-md-3">
                <div class="small text-success fw-semibold">En ligne (UP)</div>
                <div class="h4 mb-0 fw-bold text-success" id="stat-up">{{ $devices->where('status', 'up')->count() }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="card border-0 shadow-sm text-center py-2 py-md-3">
                <div class="small text-danger fw-semibold">Hors ligne (DOWN)</div>
                <div class="h4 mb-0 fw-bold text-danger" id="stat-down">{{ $devices->where('status', 'down')->count() }}</div>
            </div>
        </div>
    </div>

    <!-- Formulaire d'ajout Responsive -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white fw-bold">Ajouter un équipement</div>
        <div class="card-body">
            <form action="{{ route('devices.store') }}" method="POST" class="row g-2 g-md-3">
                @csrf
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold mb-1">Nom</label>
                    <input type="text" name="name" class="form-control" placeholder="Ex: Routeur R1" required>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold mb-1">Adresse IP</label>
                    <input type="text" name="ip_address" class="form-control" placeholder="192.168.1.1" required>
                </div>
                <div class="col-6 col-sm-4 col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Type</label>
                    <select name="type" class="form-select">
                        <option value="router">Routeur</option>
                        <option value="switch">Switch</option>
                        <option value="server">Serveur</option>
                    </select>
                </div>
                <div class="col-6 col-sm-4 col-lg-2">
                    <label class="form-label small fw-semibold mb-1">SNMP</label>
                    <input type="text" name="snmp_community" class="form-control" value="public" required>
                </div>
                <div class="col-12 col-sm-4 col-lg-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-semibold">Ajouter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Liste des équipements -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
            <span>Équipements supervisés</span>
            <span class="badge bg-primary rounded-pill" id="devices-badge-count">{{ $devices->count() }}</span>
        </div>

        <!-- Vue Tableau (Écrans >= 768px) -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0 text-nowrap">
                <thead class="table-light">
                    <tr>
                        <th>Nom</th>
                        <th>Adresse IP</th>
                        <th>Type</th>
                        <th>Statut</th>
                        <th>Latence</th>
                        <th>CPU / RAM</th>
                        <th>Uptime</th>
                        <th>Dernier test</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="devices-table-body">
                    @forelse($devices as $device)
                        <tr>
                            <td class="fw-semibold">{{ $device->name }}</td>
                            <td><code>{{ $device->ip_address }}</code></td>
                            <td class="text-uppercase small">{{ $device->type }}</td>
                            <td>
                                @if($device->status === 'up')
                                    <span class="badge bg-success">UP</span>
                                @elseif($device->status === 'down')
                                    <span class="badge bg-danger">DOWN</span>
                                @else
                                    <span class="badge bg-secondary">EN ATTENTE</span>
                                @endif
                            </td>
                            <td>{{ $device->latency_ms !== null ? $device->latency_ms . ' ms' : '-' }}</td>
                            <td>
                                {{ $device->cpu_usage !== null ? $device->cpu_usage . '%' : '-' }} /
                                {{ $device->ram_usage !== null ? $device->ram_usage . '%' : '-' }}
                            </td>
                            <td class="small">{{ $device->uptime ?? '-' }}</td>
                            <td class="small text-muted">{{ $device->last_checked_at ? $device->last_checked_at->diffForHumans() : 'Jamais' }}</td>
                            <td class="text-end">
                                <form action="{{ route('devices.destroy', $device) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Aucun équipement enregistré.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Vue Cartes Mobile / Fenêtre étroite (< 768px) -->
        <div class="d-md-none p-3" id="devices-cards-container">
            @forelse($devices as $device)
                <div class="border rounded p-3 mb-2 bg-white">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <div class="fw-bold">{{ $device->name }}</div>
                            <code class="small">{{ $device->ip_address }}</code>
                            <span class="badge bg-light text-dark border text-uppercase ms-1">{{ $device->type }}</span>
                        </div>
                        @if($device->status === 'up')
                            <span class="badge bg-success">UP</span>
                        @elseif($device->status === 'down')
                            <span class="badge bg-danger">DOWN</span>
                        @else
                            <span class="badge bg-secondary">EN ATTENTE</span>
                        @endif
                    </div>
                    <div class="small text-muted mb-2">
                        Uptime : <strong>{{ $device->uptime ?? '-' }}</strong> • {{ $device->last_checked_at ? $device->last_checked_at->diffForHumans() : 'Jamais' }}
                    </div>
                    <div class="d-flex justify-content-between align-items-center small text-muted border-top pt-2">
                        <span>Latence: <strong>{{ $device->latency_ms !== null ? $device->latency_ms . ' ms' : '-' }}</strong></span>
                        <span>CPU/RAM: <strong>{{ $device->cpu_usage ?? '-' }}% / {{ $device->ram_usage ?? '-' }}%</strong></span>
                        <form action="{{ route('devices.destroy', $device) }}" method="POST" class="d-inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Supprimer</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-3">Aucun équipement enregistré.</div>
            @endforelse
        </div>
    </div>

    <!-- Journal des Alertes -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
            <span>Journal des alertes récentes</span>
            <form action="{{ route('alerts.clear') }}" method="POST" class="d-inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-secondary py-0">Effacer</button>
            </form>
        </div>
        <div class="list-group list-group-flush" id="alerts-list">
            @forelse($alerts as $alert)
                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        @if($alert->severity === 'critical')
                            <span class="badge bg-danger me-1">CRITIQUE</span>
                        @elseif($alert->severity === 'warning')
                            <span class="badge bg-warning text-dark me-1">ALERTE</span>
                        @else
                            <span class="badge bg-info text-dark me-1">INFO</span>
                        @endif
                        <span class="small">{{ $alert->message }}</span>
                    </div>
                    <small class="text-muted">{{ $alert->created_at->diffForHumans() }}</small>
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-3 small">Aucune alerte enregistrée.</div>
            @endforelse
        </div>
    </div>

</div>

<script>
    const csrfToken = "{{ csrf_token() }}";
    const statusUrl = "{{ route('devices.status') }}";

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function statusBadge(status) {
        if (status === 'up') return '<span class="badge bg-success">UP</span>';
        if (status === 'down') return '<span class="badge bg-danger">DOWN</span>';
        return '<span class="badge bg-secondary">EN ATTENTE</span>';
    }

    function alertBadge(severity) {
        if (severity === 'critical') return '<span class="badge bg-danger me-1">CRITIQUE</span>';
        if (severity === 'warning') return '<span class="badge bg-warning text-dark me-1">ALERTE</span>';
        return '<span class="badge bg-info text-dark me-1">INFO</span>';
    }

    async function refreshDashboard() {
        try {
            const response = await fetch(statusUrl, {
                headers: { 'Accept': 'application/json' }
            });
            if (!response.ok) return;

            const data = await response.json();

            document.getElementById('stat-total').textContent = data.stats.total;
            document.getElementById('stat-up').textContent = data.stats.up;
            document.getElementById('stat-down').textContent = data.stats.down;
            document.getElementById('devices-badge-count').textContent = data.stats.total;

            // Mise à jour du tableau desktop
            const tbody = document.getElementById('devices-table-body');
            if (data.devices.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Aucun équipement enregistré.</td></tr>';
            } else {
                tbody.innerHTML = data.devices.map(d => `
                    <tr>
                        <td class="fw-semibold">${escapeHtml(d.name)}</td>
                        <td><code>${escapeHtml(d.ip_address)}</code></td>
                        <td class="text-uppercase small">${escapeHtml(d.type)}</td>
                        <td>${statusBadge(d.status)}</td>
                        <td>${d.latency_ms !== null ? escapeHtml(d.latency_ms) + ' ms' : '-'}</td>
                        <td>${d.cpu_usage !== null ? escapeHtml(d.cpu_usage) + '%' : '-'} / ${d.ram_usage !== null ? escapeHtml(d.ram_usage) + '%' : '-'}</td>
                        <td class="small">${d.uptime ? escapeHtml(d.uptime) : '-'}</td>
                        <td class="small text-muted">${escapeHtml(d.last_checked_human)}</td>
                        <td class="text-end">
                            <form action="${escapeHtml(d.delete_url)}" method="POST" class="d-inline">
                                <input type="hidden" name="_token" value="${csrfToken}">
                                <input type="hidden" name="_method" value="DELETE">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                `).join('');
            }

            // Mise à jour des cartes mobiles
            const cards = document.getElementById('devices-cards-container');
            if (data.devices.length === 0) {
                cards.innerHTML = '<div class="text-center text-muted py-3">Aucun équipement enregistré.</div>';
            } else {
                cards.innerHTML = data.devices.map(d => `
                    <div class="border rounded p-3 mb-2 bg-white">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <div class="fw-bold">${escapeHtml(d.name)}</div>
                                <code class="small">${escapeHtml(d.ip_address)}</code>
                                <span class="badge bg-light text-dark border text-uppercase ms-1">${escapeHtml(d.type)}</span>
                            </div>
                            ${statusBadge(d.status)}
                        </div>
                        <div class="small text-muted mb-2">
                            Uptime : <strong>${d.uptime ? escapeHtml(d.uptime) : '-'}</strong> • ${escapeHtml(d.last_checked_human)}
                        </div>
                        <div class="d-flex justify-content-between align-items-center small text-muted border-top pt-2">
                            <span>Latence: <strong>${d.latency_ms !== null ? escapeHtml(d.latency_ms) + ' ms' : '-'}</strong></span>
                            <span>CPU/RAM: <strong>${d.cpu_usage ?? '-'}% / ${d.ram_usage ?? '-'}%</strong></span>
                            <form action="${escapeHtml(d.delete_url)}" method="POST" class="d-inline">
                                <input type="hidden" name="_token" value="${csrfToken}">
                                <input type="hidden" name="_method" value="DELETE">
                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Supprimer</button>
                            </form>
                        </div>
                    </div>
                `).join('');
            }

            // Mise à jour du journal des alertes
            const alertsList = document.getElementById('alerts-list');
            if (data.alerts.length === 0) {
                alertsList.innerHTML = '<div class="list-group-item text-center text-muted py-3 small">Aucune alerte enregistrée.</div>';
            } else {
                alertsList.innerHTML = data.alerts.map(a => `
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            ${alertBadge(a.severity)}
                            <span class="small">${escapeHtml(a.message)}</span>
                        </div>
                        <small class="text-muted">${escapeHtml(a.created_human)}</small>
                    </div>
                `).join('');
            }
        } catch (e) {
            // Ignorer silencieusement une erreur réseau temporaire
        }
    }

    setInterval(refreshDashboard, 10000);
</script>
</body>
</html>
