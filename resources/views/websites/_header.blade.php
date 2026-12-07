<div class="cbh-page-header mb-3">
    <div style="display:flex;align-items:center;gap:0.75rem;">
        <a href="{{ route('websites.index') }}"
           class="cbh-btn cbh-btn-secondary cbh-btn-icon"
           title="Back to Websites">
            <i class="bi bi-arrow-left"></i>
        </a>
        <div>
            <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                <h1 class="cbh-page-title">{{ $website->website_name }}</h1>
                @if ($website->status === 1)
                    <span class="cbh-badge cbh-badge-success">
                        <i class="bi bi-circle-fill" style="font-size:0.4rem;"></i>
                        Active
                    </span>
                @else
                    <span class="cbh-badge cbh-badge-neutral">Inactive</span>
                @endif
                @if ($website->provisioning_status === 'provisioned')
                    <span class="cbh-badge cbh-badge-success"><i class="bi bi-database-check"></i> Provisioned</span>
                @elseif ($website->provisioning_status === 'failed')
                    <span class="cbh-badge cbh-badge-danger"><i class="bi bi-database-exclamation"></i> Provisioning Failed</span>
                @elseif ($website->provisioning_status === 'provisioning')
                    <span class="cbh-badge cbh-badge-info"><i class="bi bi-arrow-repeat"></i> Provisioning</span>
                @else
                    <span class="cbh-badge cbh-badge-warning"><i class="bi bi-database-dash"></i> Pending Provisioning</span>
                @endif
                <span class="cbh-badge cbh-badge-neutral">#CBH-{{ str_pad($website->id, 4, '0', STR_PAD_LEFT) }}</span>
            </div>
            <p class="cbh-page-subtitle">
                <span class="cbh-domain">{{ $website->domain }}</span>
                <span class="cbh-badge cbh-badge-neutral" style="font-size:0.7rem;">{{ strtoupper($website->protocol) }}</span>
                &middot;
                <span class="cbh-provider">
                    <i class="bi bi-cloud"></i>
                    {{ ucfirst($website->provider) }}
                </span>
                @if ($website->customer)
                    &middot;
                    <span class="text-secondary">
                        <i class="bi bi-person"></i> {{ $website->customer->name }}
                    </span>
                @endif
            </p>
        </div>
    </div>
    <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
        <button type="button"
                class="cbh-btn cbh-btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#publishSyncAllModal-{{ $website->id }}">
            <i class="bi bi-cloud-upload"></i>
            Publish / Sync All
        </button>
        <a href="{{ $website->url }}" target="_blank" rel="noopener noreferrer" class="cbh-btn cbh-btn-secondary">
            <i class="bi bi-box-arrow-up-right"></i>
            Visit Site
        </a>
        <a href="{{ route('websites.theme.index', $website) }}" class="cbh-btn cbh-btn-secondary" title="Manage Theme Settings">
            <i class="bi bi-palette"></i>
            Theme Settings
        </a>
        <a href="{{ route('websites.edit', $website) }}" class="cbh-btn cbh-btn-secondary">
            <i class="bi bi-pencil"></i>
            Edit Details
        </a>
    </div>
</div>

{{-- Publish / Sync All Confirmation Modal --}}
<div class="modal fade" id="publishSyncAllModal-{{ $website->id }}" tabindex="-1" aria-labelledby="publishSyncAllLabel-{{ $website->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:12px;border-color:var(--cbh-border);">
            <div class="modal-header" style="border-bottom:1px solid var(--cbh-border);padding:1.25rem 1.5rem 1rem;">
                <h5 class="modal-title fw-bold" id="publishSyncAllLabel-{{ $website->id }}">
                    <i class="bi bi-cloud-upload text-primary me-1"></i>
                    Publish &amp; Synchronize All Website Data
                </h5>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('websites.publish_sync', $website) }}">
                @csrf
                <div class="modal-body" style="padding:1rem 1.5rem;font-size:0.875rem;">
                    <p class="mb-2">This will synchronize the following configuration and content for <strong>{{ $website->website_name }}</strong> to its tenant database and refresh all public API/page caches:</p>
                    <ul class="mb-2 text-secondary" style="padding-left:1.25rem;">
                        <li>Theme assignment, palette, typography &amp; appearance overrides</li>
                        <li>General &amp; public/private website settings</li>
                        <li>Media library metadata &amp; public asset URLs</li>
                        <li>Website &amp; page SEO metadata</li>
                        <li>Published pages, template assignments &amp; page sections</li>
                    </ul>
                    <p class="mb-0 text-muted" style="font-size:0.8rem;">Tenant-only local settings are preserved automatically.</p>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--cbh-border);padding:1rem 1.5rem;gap:0.5rem;">
                    <button type="button" class="cbh-btn cbh-btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cbh-btn cbh-btn-primary">
                        <i class="bi bi-check2-circle"></i>
                        Confirm Publish / Sync All
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Workspace Subnavigation Tabs --}}
<nav class="cbh-subnav" aria-label="Website Workspace Navigation">
    <a href="{{ route('websites.show', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'overview' ? 'active' : '' }}">
        <i class="bi bi-info-circle"></i>
        <span>Overview</span>
    </a>
    <a href="{{ route('websites.pages.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'pages' ? 'active' : '' }}">
        <i class="bi bi-file-earmark-text"></i>
        <span>Pages &amp; Sections</span>
    </a>
    <a href="{{ route('websites.theme.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'theme' ? 'active' : '' }}">
        <i class="bi bi-palette"></i>
        <span>Theme Settings</span>
    </a>
    <a href="{{ route('websites.domains.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'domains' ? 'active' : '' }}">
        <i class="bi bi-hdd-network"></i>
        <span>Domains &amp; SSL</span>
    </a>
    <a href="{{ route('websites.database.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'database' ? 'active' : '' }}">
        <i class="bi bi-database"></i>
        <span>Database</span>
    </a>
    <a href="{{ route('websites.media.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'media' ? 'active' : '' }}">
        <i class="bi bi-images"></i>
        <span>Media Library</span>
    </a>
    <a href="{{ route('websites.settings.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'settings' ? 'active' : '' }}">
        <i class="bi bi-sliders"></i>
        <span>Site Settings</span>
    </a>
    <a href="{{ route('websites.seo.index', $website) }}"
       class="cbh-subnav-item {{ ($activeTab ?? '') === 'seo' ? 'active' : '' }}">
        <i class="bi bi-search-heart"></i>
        <span>SEO &amp; Metadata</span>
    </a>
</nav>
