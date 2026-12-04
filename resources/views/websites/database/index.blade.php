@extends('layouts.dashboard')

@section('title', 'Database — ' . $website->website_name)
@section('breadcrumb', 'Database')

@section('content')
@include('websites._header', ['activeTab' => 'database'])

@if ($website->provisioning_status === 'failed' && $provisioningError)
    <div class="cbh-alert cbh-alert-danger mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill cbh-alert-icon" style="font-size:1.25rem;"></i>
        <div>
            <strong style="display:block;font-size:0.95rem;">Last Provisioning Attempt Failed</strong>
            <p class="mb-0" style="font-size:0.85rem;">{{ $provisioningError }}</p>
        </div>
    </div>
@endif

@if ($errors->any())
    <div class="cbh-alert cbh-alert-danger mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill cbh-alert-icon"></i>
        <div>
            <strong>Please review the validation errors below:</strong>
            <ul class="mb-0 mt-1 ps-3" style="font-size:0.82rem;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<div class="row g-4">
    {{-- Left Column: Overview + Edit Credentials + Retry Provisioning --}}
    <div class="col-12 col-lg-7">

        {{-- Database Overview --}}
        <div class="cbh-card mb-4">
            <div class="cbh-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="cbh-card-title mb-0">
                        <i class="bi bi-database-fill me-1" style="color:var(--cbh-brand-500);"></i>
                        Database Overview
                    </h2>
                    <p class="cbh-card-subtitle mb-0">Current tenant database configuration and verification state.</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if ($connection)
                        @if ($connection->last_test_status === 'verified')
                            <span class="cbh-badge cbh-badge-success"><i class="bi bi-check-circle-fill me-1"></i> Connection Verified</span>
                        @elseif ($connection->last_test_status === 'failed')
                            <span class="cbh-badge cbh-badge-danger"><i class="bi bi-x-circle-fill me-1"></i> Connection Failed</span>
                        @else
                            <span class="cbh-badge cbh-badge-neutral"><i class="bi bi-plug-fill me-1"></i> Configured (Untested)</span>
                        @endif
                    @else
                        <span class="cbh-badge cbh-badge-neutral"><i class="bi bi-plug me-1"></i> Not Configured</span>
                    @endif

                    @if ($website->provisioning_status === 'provisioned')
                        <span class="cbh-badge cbh-badge-success"><i class="bi bi-database-check me-1"></i> Provisioned</span>
                    @elseif ($website->provisioning_status === 'failed')
                        <span class="cbh-badge cbh-badge-danger"><i class="bi bi-database-exclamation me-1"></i> Failed</span>
                    @elseif ($website->provisioning_status === 'provisioning')
                        <span class="cbh-badge cbh-badge-info"><i class="bi bi-arrow-repeat me-1"></i> Provisioning</span>
                    @else
                        <span class="cbh-badge cbh-badge-warning"><i class="bi bi-database-dash me-1"></i> Pending</span>
                    @endif
                </div>
            </div>

            <div class="cbh-card-body">
                @if ($connection)
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Driver</div>
                            <div class="fw-semibold" style="font-size:0.92rem;">{{ strtoupper($connection->driver) }}</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Database Name</div>
                            <div class="fw-semibold font-monospace" style="font-size:0.92rem;">{{ $connection->database }}</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Host</div>
                            <div class="font-monospace" style="font-size:0.88rem;">{{ $connection->host }}</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Port</div>
                            <div class="font-monospace" style="font-size:0.88rem;">{{ $connection->port }}</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Username</div>
                            <div class="font-monospace" style="font-size:0.88rem;">{{ $connection->username }}</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Password</div>
                            <div style="font-size:0.85rem;">
                                <span class="cbh-badge cbh-badge-neutral">
                                    <i class="bi bi-shield-lock-fill me-1"></i>
                                    {{ $connection->password !== null && $connection->password !== '' ? 'Configured (••••••••)' : 'Empty / Not Set' }}
                                </span>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Last Connection Test</div>
                            <div style="font-size:0.84rem;color:var(--cbh-neutral-600);">
                                @if ($connection->last_tested_at)
                                    {{ $connection->last_tested_at->format('M j, Y g:i A') }}
                                    @if ($connection->last_test_status === 'verified')
                                        <span class="text-success fw-semibold">(Verified)</span>
                                    @elseif ($connection->last_test_status === 'failed')
                                        <span class="text-danger fw-semibold">(Failed)</span>
                                    @endif
                                @else
                                    Not tested yet
                                @endif
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-uppercase text-muted fw-semibold" style="font-size:0.72rem;letter-spacing:0.05em;">Last Provisioning Attempt</div>
                            <div style="font-size:0.84rem;color:var(--cbh-neutral-600);">
                                {{ $website->last_provisioning_attempt_at?->format('M j, Y g:i A') ?? '—' }}
                            </div>
                        </div>
                        @if ($connection->last_test_message)
                            <div class="col-12">
                                <div class="p-2 rounded bg-light border" style="font-size:0.8rem;color:var(--cbh-neutral-600);">
                                    <strong>Latest Check:</strong> {{ $connection->last_test_message }}
                                </div>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="cbh-empty" style="padding:1.75rem 1rem;">
                        <div class="cbh-empty-icon"><i class="bi bi-database-dash"></i></div>
                        <p class="cbh-empty-title">No tenant database connection configured</p>
                        <p class="cbh-empty-body">Use the Provision or Connect Database form below to create or attach a tenant database for {{ $website->website_name }}.</p>
                        @if ($website->last_provisioning_attempt_at)
                            <p class="text-muted small mb-0">Last provisioning attempt: {{ $website->last_provisioning_attempt_at->format('M j, Y g:i A') }}</p>
                        @endif
                    </div>
                @endif
            </div>

            @if ($connection)
                <div class="cbh-card-footer bg-light border-top p-3 d-flex justify-content-end gap-2">
                    <form method="POST" action="{{ route('websites.database.test', $website) }}" class="m-0">
                        @csrf
                        <button type="submit" class="cbh-btn cbh-btn-primary cbh-btn-sm">
                            <i class="bi bi-plug me-1"></i>
                            Test Connection
                        </button>
                    </form>
                </div>
            @endif
        </div>

        {{-- Edit Database Credentials --}}
        @if ($connection)
            <div class="cbh-card mb-4">
                <div class="cbh-card-header">
                    <div>
                        <h2 class="cbh-card-title mb-0">
                            <i class="bi bi-key-fill me-1" style="color:var(--cbh-brand-500);"></i>
                            Edit Database Credentials
                        </h2>
                        <p class="cbh-card-subtitle mb-0">New credentials are tested before replacing the active connection configuration.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('websites.database.update', $website) }}">
                    @csrf
                    @method('PUT')
                    <div class="cbh-card-body">
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label for="edit_driver" class="cbh-form-label">Database Driver <span class="text-danger">*</span></label>
                                <select id="edit_driver" name="driver" class="cbh-select @error('driver') is-invalid @enderror" required>
                                    @foreach ($drivers as $driverKey => $meta)
                                        <option value="{{ $driverKey }}" {{ old('driver', $connection->driver) === $driverKey ? 'selected' : '' }}>
                                            {{ $meta['label'] }} ({{ $driverKey }}){{ $meta['extension_loaded'] ? '' : ' — ext missing' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('driver')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="edit_database" class="cbh-form-label">Database Name <span class="text-danger">*</span></label>
                                <input type="text"
                                       id="edit_database"
                                       name="database"
                                       value="{{ old('database', $connection->database) }}"
                                       class="cbh-input font-monospace @error('database') is-invalid @enderror"
                                       required>
                                @error('database')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-8">
                                <label for="edit_host" class="cbh-form-label">Database Host <span class="text-danger">*</span></label>
                                <input type="text"
                                       id="edit_host"
                                       name="host"
                                       value="{{ old('host', $connection->host) }}"
                                       class="cbh-input font-monospace @error('host') is-invalid @enderror"
                                       required>
                                @error('host')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-4">
                                <label for="edit_port" class="cbh-form-label">Port <span class="text-danger">*</span></label>
                                <input type="number"
                                       id="edit_port"
                                       name="port"
                                       value="{{ old('port', $connection->port) }}"
                                       class="cbh-input font-monospace @error('port') is-invalid @enderror"
                                       required>
                                @error('port')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="edit_username" class="cbh-form-label">Username <span class="text-danger">*</span></label>
                                <input type="text"
                                       id="edit_username"
                                       name="username"
                                       value="{{ old('username', $connection->username) }}"
                                       class="cbh-input font-monospace @error('username') is-invalid @enderror"
                                       required>
                                @error('username')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="edit_password" class="cbh-form-label">New Password</label>
                                <input type="password"
                                       id="edit_password"
                                       name="password"
                                       value=""
                                       class="cbh-input @error('password') is-invalid @enderror"
                                       placeholder="Leave blank to keep existing password"
                                       autocomplete="new-password">
                                @error('password')
                                    <div class="cbh-form-error">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                    <div class="cbh-card-footer bg-light border-top p-3 d-flex justify-content-end">
                        <button type="submit" class="cbh-btn cbh-btn-primary">
                            <i class="bi bi-check-lg me-1"></i>
                            Test &amp; Save Credentials
                        </button>
                    </div>
                </form>
            </div>
        @endif

        {{-- Retry / Provision Database Form --}}
        <div class="cbh-card">
            <div class="cbh-card-header">
                <div>
                    <h2 class="cbh-card-title mb-0">
                        <i class="bi bi-arrow-clockwise me-1" style="color:var(--cbh-brand-500);"></i>
                        {{ $website->provisioning_status === 'failed' ? 'Retry Database Provisioning' : 'Provision / Reconnect Database' }}
                    </h2>
                    <p class="cbh-card-subtitle mb-0">Provide or correct database connection settings to provision or attach a tenant database.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('websites.retry_provisioning', $website) }}">
                @csrf
                <div class="cbh-card-body">
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="retry_mode" class="cbh-form-label">Provisioning Mode</label>
                            <select id="retry_mode" name="tenant_db_mode" class="cbh-select">
                                <option value="create" {{ old('tenant_db_mode', $connection ? 'connect' : 'create') === 'create' ? 'selected' : '' }}>Create New Database</option>
                                <option value="connect" {{ old('tenant_db_mode', $connection ? 'connect' : 'create') === 'connect' ? 'selected' : '' }}>Connect Existing Database</option>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="retry_driver" class="cbh-form-label">Database Driver</label>
                            <select id="retry_driver" name="driver" class="cbh-select @error('driver') is-invalid @enderror">
                                @foreach ($drivers as $driverKey => $meta)
                                    <option value="{{ $driverKey }}" {{ old('driver', $connection?->driver ?? 'mysql') === $driverKey ? 'selected' : '' }}>
                                        {{ $meta['label'] }} ({{ $driverKey }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-sm-8">
                            <label for="retry_host" class="cbh-form-label">Database Host</label>
                            <input type="text"
                                   id="retry_host"
                                   name="db_host"
                                   value="{{ old('db_host', $connection?->host ?? '127.0.0.1') }}"
                                   class="cbh-input font-monospace"
                                   placeholder="127.0.0.1">
                        </div>

                        <div class="col-12 col-sm-4">
                            <label for="retry_port" class="cbh-form-label">Port</label>
                            <input type="number"
                                   id="retry_port"
                                   name="db_port"
                                   value="{{ old('db_port', $connection?->port ?? 3306) }}"
                                   class="cbh-input font-monospace"
                                   placeholder="3306">
                        </div>

                        <div class="col-12">
                            <label for="retry_db_name" class="cbh-form-label">Database Name</label>
                            <input type="text"
                                   id="retry_db_name"
                                   name="db_name"
                                   value="{{ old('db_name', $connection?->database) }}"
                                   class="cbh-input font-monospace"
                                   placeholder="Leave blank in Create mode to auto-generate">
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="retry_username" class="cbh-form-label">Username</label>
                            <input type="text"
                                   id="retry_username"
                                   name="db_username"
                                   value="{{ old('db_username', $connection?->username ?? 'root') }}"
                                   class="cbh-input font-monospace">
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="retry_password" class="cbh-form-label">Password</label>
                            <input type="password"
                                   id="retry_password"
                                   name="db_password"
                                   value=""
                                   class="cbh-input"
                                   placeholder="Leave blank to keep stored password"
                                   autocomplete="new-password">
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="retry_run_migrations" name="run_migrations" value="1" checked>
                                <label class="form-check-label small" for="retry_run_migrations">
                                    Run missing tenant migrations safely
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="cbh-card-footer bg-light border-top p-3 d-flex justify-content-end">
                    <button type="submit" class="cbh-btn cbh-btn-primary">
                        <i class="bi bi-database-gear me-1"></i>
                        {{ $website->provisioning_status === 'failed' ? 'Retry Provisioning' : 'Provision / Connect Database' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Right Column: Credential Rotation + Driver Support Matrix --}}
    <div class="col-12 col-lg-5">
        {{-- Credential Rotation --}}
        <div class="cbh-card mb-4">
            <div class="cbh-card-header">
                <div>
                    <h2 class="cbh-card-title mb-0">
                        <i class="bi bi-arrow-repeat me-1" style="color:var(--cbh-brand-500);"></i>
                        Rotate Database Credentials
                    </h2>
                    <p class="cbh-card-subtitle mb-0">Provision a fresh database user, verify connectivity, and safely retire the previous tenant user.</p>
                </div>
            </div>
            @if ($connection)
                <form method="POST" action="{{ route('websites.database.rotate', $website) }}">
                    @csrf
                    <div class="cbh-card-body">
                        <div class="mb-3">
                            <label for="new_username" class="cbh-form-label">New Username <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text"
                                   id="new_username"
                                   name="new_username"
                                   value="{{ old('new_username') }}"
                                   class="cbh-input font-monospace"
                                   placeholder="Auto-generated if left blank">
                        </div>
                        <div class="mb-3">
                            <label for="new_password" class="cbh-form-label">New Password <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="password"
                                   id="new_password"
                                   name="new_password"
                                   value=""
                                   class="cbh-input"
                                   placeholder="Auto-generated secure password if blank"
                                   autocomplete="new-password">
                        </div>
                        <hr class="my-3">
                        <p class="text-muted small mb-2">
                            Optional privileged credentials (used only if the current tenant user lacks <code>CREATE USER</code> / <code>GRANT</code> privileges; never stored):
                        </p>
                        <div class="mb-2">
                            <label for="admin_username" class="cbh-form-label">Privileged Admin User</label>
                            <input type="text" id="admin_username" name="admin_username" class="cbh-input font-monospace" placeholder="Leave blank to use current user">
                        </div>
                        <div class="mb-3">
                            <label for="admin_password" class="cbh-form-label">Privileged Admin Password</label>
                            <input type="password" id="admin_password" name="admin_password" class="cbh-input" autocomplete="new-password">
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="drop_previous_user" name="drop_previous_user" value="1" checked>
                            <label class="form-check-label small" for="drop_previous_user">
                                Drop previous non-admin tenant user after verifying reconnection
                            </label>
                        </div>
                    </div>
                    <div class="cbh-card-footer bg-light border-top p-3 d-flex justify-content-end">
                        <button type="submit" class="cbh-btn cbh-btn-secondary">
                            <i class="bi bi-shield-check me-1"></i>
                            Rotate Credentials
                        </button>
                    </div>
                </form>
            @else
                <div class="cbh-card-body">
                    <p class="text-muted small mb-0">Credential rotation is available once a tenant database connection is configured.</p>
                </div>
            @endif
        </div>

        {{-- Driver Readiness Card --}}
        <div class="cbh-card">
            <div class="cbh-card-header">
                <h2 class="cbh-card-title mb-0">
                    <i class="bi bi-hdd-stack me-1" style="color:var(--cbh-brand-500);"></i>
                    Supported Database Drivers
                </h2>
            </div>
            <div class="cbh-card-body p-0">
                <div class="list-group list-group-flush">
                    @foreach ($drivers as $driverKey => $meta)
                        <div class="list-group-item d-flex justify-content-between align-items-center px-3 py-2">
                            <div>
                                <div class="fw-semibold" style="font-size:0.86rem;">{{ $meta['label'] }}</div>
                                <div class="text-muted font-monospace" style="font-size:0.74rem;">
                                    {{ $driverKey }} &middot; Port {{ $meta['default_port'] }} &middot; {{ $meta['pdo_extension'] }}
                                </div>
                            </div>
                            @if ($meta['extension_loaded'])
                                <span class="cbh-badge cbh-badge-success">PDO Ready</span>
                            @else
                                <span class="cbh-badge cbh-badge-warning">Ext Missing</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
