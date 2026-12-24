<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetPulse — Supervision Réseau</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container-fluid px-3 px-md-4 px-xl-5 py-3 py-md-4" style="max-width: 1400px;">

    <!-- Header Responsive -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 h3-md mb-0 fw-bold">NetPulse — Équipements Réseau</h1>
            <small class="text-muted">Supervision Ping ICMP &amp; SNMPv2c</small>
        </div>
        <form action="{{ route('devices.poll') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-dark fw-semibold">
                Scanner maintenant
            </button>
        </form>
    </div>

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
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
            <span>Équipements supervisés</span>
            <span class="badge bg-primary rounded-pill">{{ $devices->count() }}</span>
        </div>

        <!-- Vue Tableau (Écrans moyens et grands >= 768px) -->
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
                <tbody>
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
        <div class="d-md-none p-3">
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
</div>
</body>
</html>
