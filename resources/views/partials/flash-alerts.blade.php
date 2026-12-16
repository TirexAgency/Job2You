@php
    $statusMessages = [
        'profile-updated' => 'Votre profil a été mis à jour.',
        'alerts-updated' => 'Vos alertes SMS ont été mises à jour.',
        'sms-deleted' => 'La notification a été supprimée.',
        'plan-changed' => 'Votre formule a été mise à jour.',
        'cv-uploaded' => 'Votre CV a été importé. L’analyse est en attente.',
        'cv-validated' => 'Les données du CV ont été validées.',
        'verification-link-sent' => 'Un nouveau lien de vérification a été envoyé à votre adresse e-mail.',
    ];

    $toasts = [];

    foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $variant) {
        if (session()->has($key)) {
            $toasts[] = [
                'variant' => $variant,
                'message' => session($key),
                'dismissible' => true,
            ];
        }
    }

    if (session()->has('status')) {
        $status = session('status');

        $toasts[] = [
            'variant' => 'success',
            'message' => $statusMessages[$status] ?? $status,
            'dismissible' => true,
        ];
    }

    if ($errors->any()) {
        $toasts[] = [
            'variant' => 'danger',
            'message' => $errors->all(),
            'dismissible' => true,
            'persistent' => true,
        ];
    }

    $toastIcons = [
        'success' => 'bi-check-circle-fill',
        'danger' => 'bi-exclamation-octagon-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info' => 'bi-info-circle-fill',
    ];
@endphp

@if (! empty($toasts))
    <div class="toast-container position-fixed top-0 end-0 p-3" id="appToasts" aria-live="polite" aria-atomic="true">
        @foreach ($toasts as $toast)
            @php
                $isPersistent = $toast['persistent'] ?? false;
                $messages = is_array($toast['message']) ? $toast['message'] : [$toast['message']];
            @endphp

            <div
                class="toast app-toast app-toast--{{ $toast['variant'] }}"
                role="{{ $toast['variant'] === 'danger' ? 'alert' : 'status' }}"
                aria-live="{{ $toast['variant'] === 'danger' ? 'assertive' : 'polite' }}"
                aria-atomic="true"
                data-bs-autohide="{{ $isPersistent ? 'false' : 'true' }}"
                data-bs-delay="{{ $isPersistent ? '0' : '6000' }}"
            >
                <div class="toast-body">
                    <span class="app-toast-icon" aria-hidden="true">
                        <i class="bi {{ $toastIcons[$toast['variant']] ?? 'bi-info-circle-fill' }}"></i>
                    </span>

                    <div class="app-toast-content">
                        @if (count($messages) > 1)
                            <p class="app-toast-title mb-1">Merci de corriger les erreurs suivantes</p>
                            <ul class="app-toast-list mb-0">
                                @foreach ($messages as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="app-toast-title mb-0">{{ $messages[0] }}</p>
                        @endif
                    </div>

                    <button type="button" class="btn-close app-toast-close" data-bs-dismiss="toast" aria-label="Fermer la notification"></button>
                </div>
            </div>
        @endforeach
    </div>
@endif
