<?php

declare(strict_types=1);

// UI strings for the publishable stubs (settings page + grace-period banner). The three
// legal kinds stay separately labeled ('contracts' / 'acknowledgements' / 'consents'). Informal (tú).
return [
    // The version line of the document-fragment stub. It is not decoration: somebody reading that
    // fragment in a dialog is about to agree to it, and which version they read is the fact a ledger
    // row will later claim. A fragment showing the text and hiding the version would leave that row
    // unverifiable from the only side that matters — the reader's.
    'document_version' => 'Versión :version',
    'document_language' => 'Idioma de este texto: :language',

    'settings_heading' => 'Tus consentimientos',
    'contracts_heading' => 'Contratos',
    'acknowledgements_heading' => 'Documentos leídos',
    'consents_heading' => 'Consentimientos',

    // The sentence under each group's heading, where the WireKit views stand the group in a card.
    'contracts_description' => 'Las condiciones que has aceptado.',
    'acknowledgements_description' => 'Documentos que has leído. Leer uno no equivale a consentir.',
    'consents_description' => 'Puedes retirar un consentimiento en cualquier momento, con la misma facilidad con la que lo diste.',

    // Empty states. A group with no entries used to render its heading over nothing, and that is
    // not the rare case it looks like: statusFor() reads the `legal_documents` table, which a
    // freshly installed package has nothing in until `legal-consent:publish` runs — so an empty
    // screen is the shipping state every consumer meets first, and three bare headings read as
    // broken rather than as "nothing yet". `nothing_published` covers all three being empty at
    // once, where one sentence says more than three.
    'nothing_published' => 'Aquí todavía no hay nada: no se ha publicado ningún texto legal.',
    'nothing_published_title' => 'Todavía no hay textos legales',
    'nothing_published_description' => 'Tus contratos, los documentos leídos y tus consentimientos aparecerán aquí en cuanto se publiquen textos legales.',
    'contracts_empty' => 'Ningún contrato.',
    'acknowledgements_empty' => 'Nada leído.',
    'consents_empty' => 'Ningún consentimiento.',
    // The double opt-in's middle state. It needs saying because it is the one position the screen
    // cannot show any other way: entered but not yet confirmed looks exactly like never entered,
    // so without this the subject is invited to enter themselves again — and the second request
    // supersedes the first, which stops the confirmation link already in their inbox from working.
    'confirmation_pending' => 'Pendiente de confirmación: revisa tu buzón.',
    'grant' => 'Dar',
    'withdraw' => 'Retirar',
    // Per-item accessible name for the withdraw control: with N consents, N buttons all
    // labeled just 'withdraw' are indistinguishable in a screen reader's button list
    // (WCAG 2.4.6). The grant was document-specific; the withdrawal must be too.
    'grant_for' => 'Dar: :title',
    'withdraw_for' => 'Retirar: :title',
    // Accessible name for the link to a document's full text. Every row that shows a document
    // carries one, and with N rows a link labeled just 'read' is indistinguishable in a screen
    // reader's link list (WCAG 2.4.4) — the title is what makes each one nameable.
    'read_document' => 'Leer :title',
    'review' => 'Revisar ahora',
    'required_legend' => 'Obligatorio',
    // Accessible name for the banner region (it is a `complementary`/`region` landmark,
    // not a live region — a live region present at page load never announces anyway).
    'banner_label' => 'Avisos legales',
    'banner_label_reconsent' => 'Avisos legales: consentimiento necesario',
    'banner_label_info' => 'Avisos legales: para información',
    'banner_label_deemed' => 'Avisos legales: plazo de oposición',

    // The countdown's expired states — a statement about the subject's position, so each
    // is translated, never left to an English fallback on a legal surface.
    'enforced_now' => 'En vigor desde ahora',
    'objection_closed' => 'Plazo de oposición cerrado',
    'submit' => 'Aceptar y continuar',
    // Shown beside the submit while the request is in flight; the button itself carries
    // aria-busy, so this is the sighted half of the same state. A screen's status region
    // says it as well once an action has run for a second.
    'working' => 'Un momento…',
    // Read after the name of a link that opens a new tab, as its description. It stands
    // apart from the link, so it is spoken in the language of the page rather than the
    // language of the document the link names.
    'opens_in_new_tab' => 'Se abre en una pestaña nueva.',
    'all_current' => 'Todo está al día — no hay nada que hacer.',
    // The one state a settings screen must not blur: a new major version is waiting, so
    // this is the invitation to do voluntarily what the gate will otherwise compel.
    'action_required' => 'Acción necesaria',
    'retired' => 'Ya no se ofrece',
    'consent_given' => 'Otorgado',
    'consent_not_given' => 'No otorgado',
    'held_since' => 'desde el :date',
    'held_version_since' => 'desde el :date (v:version)',

    // Grace-period remaining time (trans_choice): pluralization + effective-today case.
    'days_left' => '{0}En vigor hoy|{1}Queda :count día|[2,*]Quedan :count días',
    'updated_note' => 'Actualizado — no se requiere ninguna acción.',
    'object_review' => 'Revisar u oponerte',

    // The withdraw confirmation. Art. 7(3) sentence 3: withdrawal must be as easy as
    // giving consent — so this asks once, states the consequence, and never nags.
    'withdraw_confirm_title' => '¿Retirar el consentimiento?',
    'withdraw_confirm_body' => 'Se retirará tu consentimiento para «:title». Surte efecto de inmediato y no afecta a la licitud del tratamiento anterior.',
    'cancel' => 'Cancelar',
    // The deemed-consent changes on the re-consent form, the page the notice and the banner send the
    // subject to, until they take effect. Objecting and terminating each write an irreversible row,
    // so each asks once.
    'upcoming_changes_heading' => 'Cambios contractuales próximos',
    'object' => 'Oponerse',
    'object_for' => 'Oponerse: :title',
    'terminate' => 'Rescindir gratuitamente',
    'terminate_for' => 'Rescindir gratuitamente: :title',
    'object_confirm_title' => '¿Oponerse al cambio?',
    'object_confirm_body' => 'El cambio en «:title» no contará entonces como tu aceptación. Tu oposición se registra con la hora en que la envíes.',
    'object_confirm_every_change' => 'Tu oposición vale para todos los cambios en «:title» a los que todavía puedes oponerte aquí.',
    'terminate_confirm_title' => '¿Rescindir gratuitamente?',
    'terminate_confirm_body' => 'Rescindes el contrato «:title» de forma gratuita antes de que el cambio surta efecto. Tu rescisión se registra con la hora en que la envíes.',

    // Admin screens (LegalTextManager / LegalTextEditor).
    'admin_heading' => 'Textos legales',
    'admin_grid_label' => 'Estado de cada texto por idioma',
    'admin_policy' => 'Los textos se editan por idioma, los revisa una persona y luego se publican en todos los idiomas a la vez. Una traducción automática nunca puede publicarse hasta que alguien la revise, y la frase de aceptación es texto fijo: nunca se traduce automáticamente.',
    'admin_document' => 'Documento',
    'admin_not_written' => 'Sin redactar',
    'admin_not_written_short' => 'Sin texto',
    'review_state_draft' => 'Borrador',
    'review_state_draft_description' => 'Escrito, pero todavía nadie responde por él. Un documento que las personas aceptan no se publica mientras alguno de sus idiomas siga siendo un borrador.',
    'review_state_draft_short' => 'Borrador',
    'review_state_reviewed' => 'Revisado',
    'review_state_reviewed_description' => 'Una persona ha leído este idioma y responde por él. No está en línea hasta que se publica el documento.',
    'review_state_reviewed_short' => 'Revisado',
    'blocking_not_draft_backed' => 'este documento no toma su texto del almacén de borradores',
    'blocking_no_draft' => 'todavía no se ha escrito ningún borrador',
    'blocking_not_reviewed' => 'todavía no lo ha revisado una persona',
    'blocking_stale_translation' => 'el texto original cambió después de revisar esta traducción',
    'blocking_no_change_description' => 'todavía no se ha escrito ninguna descripción del cambio',
    'blocking_incomplete_change_description' => 'a la descripción del cambio le falta el titular o el impacto',
    'blocking_stale_change_description' => 'el texto legal cambió después de escribir esta descripción del cambio',
    'blocking_nothing_to_release' => 'sin cambios desde la última publicación',
    'admin_machine' => 'Borrador automático',
    'admin_machine_short' => 'Automático',
    'admin_needs_update' => 'Necesita actualización',
    'admin_needs_update_short' => 'Desfasado',
    'admin_unpublished' => 'Cambios sin publicar',
    'admin_unpublished_short' => 'Inédito',
    'admin_release_all' => 'Publicar todos los idiomas',
    'admin_release_confirm_title' => '¿Publicar todos los idiomas?',
    'admin_release_confirm_body' => 'Todos los idiomas de este texto se publican juntos como una versión. Esto no se puede deshacer: un cambio es una versión nueva y superior.',
    'admin_release_leaves_out' => '{1} Esta publicación deja fuera :languages. Ese idioma conserva la versión ya publicada en él, si la hay, hasta que se publique su propia traducción.|[2,*] Esta publicación deja fuera :languages. Conservan la versión ya publicada en ellos, si la hay, hasta que se publique su propia traducción.',
    'admin_release_headings' => 'Encabezados: :headings',
    'admin_stale' => 'El texto de origen cambió después de revisar esta traducción: revísala de nuevo antes de publicar.',
    'admin_stale_unconfirmed' => 'Esta traducción nunca se ha confirmado con el texto de origen: revísala antes de publicar.',
    'admin_save' => 'Guardar',
    'admin_translate' => 'Traducir desde :locale',
    'admin_translate_running' => 'Traducción en curso…',
    'admin_mark_reviewed' => 'Marcar como revisado',
    'admin_review_state' => 'Estado de revisión:',
    'admin_discard' => 'Descartar borrador',
    'admin_discard_confirm_title' => '¿Descartar el borrador?',
    'admin_discard_confirm_body' => 'Se eliminará el borrador de :locale. Las versiones publicadas no se tocan.',
    'admin_status_draft_discarded' => 'El borrador ha sido descartado.',
    'admin_status_source_not_discarded' => 'El borrador de origen no puede descartarse: cada traducción mide su actualidad con él.',
    'admin_status_no_draft_to_discard' => 'No hay borrador para este idioma.',
    'admin_preview' => 'Vista previa',
    'granted_confirmation' => 'Consentimiento otorgado. Puedes retirarlo cuando quieras.',
    'withdrawn_confirmation' => 'Consentimiento retirado. Surte efecto de inmediato.',
    'objected_confirmation' => 'Oposición registrada, con la hora en que la enviaste.',
    'terminated_confirmation' => 'Rescisión registrada, con la hora en que la enviaste.',
    // The refusal a subject can actually reach — a stale page, a hand-built post or a custom
    // stub asking to withdraw something that was never a consent. It states the position
    // without the document key or the internal type: those are the operator's business, and
    // they go to the log.
    'not_withdrawable' => 'Este documento no se puede retirar — solo se puede retirar un consentimiento que diste voluntariamente.',

    // Re-consent submit confirmation + plain admin-stub labels (announced / localized).
    'reconsent_recorded' => 'Gracias — tu consentimiento se ha registrado.',
    'reconsent_changed' => 'Este documento cambió desde que abriste esta página. Revisa la versión actual antes de dar tu consentimiento.',
    'reconsent_none_selected' => 'Marca cada elemento que aceptas antes de continuar.',
    'reconsent_box_unticked' => 'Aún sin marcar.',
    'admin_body_label' => 'Texto (HTML saneado)',
    'admin_preview_label' => 'Vista previa del texto publicado',
    'admin_edit_for_state' => 'Editar :key (:locale) — :state',
    'admin_cell_name' => ':shown — :name',
    'admin_status_saved' => 'Guardado. Se requiere una revisión antes de poder publicar este texto.',
    'admin_status_not_saved' => 'No se ha guardado — :reason',
    'admin_status_source_not_translated' => 'El idioma de origen se redacta, no se traduce.',
    'admin_status_no_source' => 'Escribe primero el texto de origen — no hay nada que traducir.',
    // The status a queued translation reports. It names where the result will appear rather than
    // asking the reader to do anything, because there is nothing for them to do: the page polls
    // while the job runs and stops when it stops.
    'admin_status_translation_queued' => 'La traducción está en curso. Aparecerá aquí en cuanto termine.',
    'admin_status_translation_running' => 'Ya hay una traducción en curso para este borrador. Su resultado aparecerá aquí en cuanto termine.',

    'admin_status_machine_translated' => 'Traducido automáticamente. Una persona debe revisarlo antes de poder publicarlo.',
    'admin_status_translation_failed' => 'La traducción no ha terminado. El borrador no ha cambiado y puedes volver a intentarlo.',

    /** The button that closes the document dialog on a consent form. */
    'dialog_close' => 'Cerrar',
    /** The link in the document dialog that opens the same text as its own page, in a new tab. */
    'dialog_open_page' => 'Abrir como página',
    'dialog_loading' => 'Cargando el texto …',
    'dialog_failed' => 'No se ha podido cargar el texto.',
    'admin_status_reviewed' => 'Marcado como revisado. Este texto ya se puede publicar.',
    'admin_status_no_draft_to_review' => 'No hay borrador para este idioma, así que no hay nada que marcar como revisado.',
    'admin_status_changed_before_review' => 'El texto se modificó después de mostrarse aquí, por eso no se ha marcado como revisado. Vuelve a cargarlo y revisa la versión actual.',
    'admin_status_release_blocked' => '«:key» no se publicó: :reasons',
    'admin_status_released' => '«:key» publicado en :count idioma(s) — afecta a :affects persona(s).',
    'admin_status_released_uncounted' => '«:key» publicado en :count idioma(s). El tiempo previsto no bastó para contar a las personas afectadas.',
    'admin_status_wording_changed' => 'La frase de aceptación ha cambiado en :languages, y cada consentimiento a partir de ahora registra la nueva.',
    'admin_save_and_release' => 'Guardar y publicar',
    'admin_release_dialog_title' => 'Publicar «:document»',
    'admin_release_dialog_mode' => 'Cómo se publica',
    'admin_release_dialog_languages' => 'Idiomas',
    'admin_release_dialog_left_out' => 'Quedan fuera',
    'admin_release_dialog_version' => 'Versión',
    'admin_release_dialog_dates' => 'Fechas',
    'admin_release_dialog_regime' => 'Régimen jurídico',
    'admin_release_dialog_heading' => 'Encabezado',
    'admin_release_dialog_sentence' => 'Frase de aceptación',
    'admin_release_dialog_generic_sentence' => 'La frase general, porque este documento no tiene una propia. Dale una en lang/vendor/legal-consent/:locale/wording.php.',
    'admin_release_dialog_window' => 'anuncio :announce, plazo de oposición :deadline, vigente desde :enforce',
    'admin_release_dialog_now' => 'vigente de inmediato',
    'admin_release_dialog_reviewer' => 'Al confirmar, firmas también :language como revisado por ti.',
    'admin_release_dialog_confirm' => 'Confirmar y publicar',
    'admin_status_release_dialog_open' => 'Guardado. Revisa lo que hace la publicación y confírmala.',
    'admin_status_mode_not_offered' => 'Este documento no se puede publicar así.',
    // The modes "save and publish" offers, by NoticeMode value: a label and its consequence.
    'admin_release_modes' => [
        'active_reconsent' => ['label' => 'Pedir que todos lo acepten de nuevo', 'consequence' => 'Todos tienen que aceptar la nueva versión antes de continuar. Se convierte en una nueva versión principal.'],
        'deemed_consent' => ['label' => 'Con plazo de oposición', 'consequence' => 'Todos reciben un aviso y pueden oponerse hasta el plazo de oposición; quien calla, acepta. Rigen las fechas del formulario con plazo de oposición.'],
        'info_push' => ['label' => 'Anunciarlo', 'consequence' => 'Todos reciben un aviso, y nadie tiene que aceptar nada.'],
        'silent_editorial' => ['label' => 'Sin aviso, como cambio de redacción', 'consequence' => 'Nadie lo nota: un cambio de redacción sin aviso y sin aceptación, como una errata.'],
    ],
    'admin_translation_heading' => 'Añadir :language',
    'admin_translation_explainer' => 'No cambia nada del contrato y solo añade el idioma: :language recibe la versión :version, que ya rige en los demás idiomas. Nadie tiene que volver a aceptarla.',
    'admin_translation_submit' => 'Publicar el idioma',
    'admin_status_translation_published' => ':language está publicado, en la versión :version. Nada del contrato cambia.',
    'admin_status_translation_not_offered' => 'Este idioma no se puede añadir por separado: ya está publicado, ningún otro idioma tiene una versión vigente que lo permita, o la fuente ya lleva una versión nueva. Publícalo con el próximo cambio.',
    'admin_first_publication_heading' => 'Publicar por primera vez',
    // By the mode a first publication takes, DocumentType::materialChangeMode().
    'admin_first_publication_explainer' => [
        'active_reconsent' => 'Este texto nunca se ha publicado. Rige desde ahora, y cada persona lo acepta por primera vez en su próxima visita. No hay plazo, porque todavía no hay nada a lo que oponerse.',
        'info_push' => 'Este texto nunca se ha publicado. Rige desde ahora y se anuncia a todas las personas a las que afecta. No hay plazo, porque todavía no hay nada a lo que oponerse.',
        'silent_editorial' => 'Este texto nunca se ha publicado. Rige desde ahora y sale sin aviso: nadie tiene que aceptarlo y nadie recibe un aviso.',
        'deemed_consent' => 'Este texto nunca se ha publicado. Rige desde ahora. No hay plazo, porque todavía no hay nada a lo que oponerse.',
    ],
    'admin_first_publication_submit' => 'Publicar ahora',
    'admin_status_already_published' => 'Este texto ya está publicado. Publica un cambio con el formulario de abajo.',
    'admin_deemed_heading' => 'Publicar con plazo de oposición',
    'admin_deemed_explainer' => 'Un cambio con consentimiento tácito vincula si el plazo de oposición termina sin oposición. El plazo debe respetar como mínimo el preaviso legal.',
    'admin_deemed_announce' => 'Anunciar el',
    'admin_deemed_deadline' => 'Fecha límite de oposición',
    'admin_deemed_enforce' => 'En vigor desde',
    'admin_deemed_regime' => 'Régimen jurídico',
    'admin_deemed_regime_none' => 'Sin clasificar',
    'admin_deemed_change_class' => 'Clase de cambio (opcional)',
    'admin_deemed_change_class_hint' => 'Una etiqueta propia para encontrar este cambio más adelante, por ejemplo en una auditoría. La línea de comandos acepta la misma etiqueta. Puedes dejar el campo vacío.',
    'admin_deemed_offers_termination' => 'Concede un derecho de rescisión gratuito',
    'admin_deemed_keeps_unmodified' => 'Mantiene disponible la versión sin modificar',
    'admin_deemed_offers_termination_hint' => 'Necesario cuando la ley concede un derecho de rescisión gratuito ante un cambio así, por ejemplo en servicios de pago (§ 675g Abs. 2 BGB), productos digitales (§ 327r Abs. 3 BGB) o plataformas para usuarios profesionales (art. 3, apdo. 2, Reglamento (UE) 2019/1150).',
    'admin_deemed_keeps_unmodified_hint' => 'Quien se opone conserva la versión que ya tiene. Si así un producto digital para consumidores sigue siendo utilizable sin cambios ni costes adicionales, no hay derecho de rescisión (§ 327r Abs. 4 BGB).',
    'admin_deemed_lead_mode' => '{1} Al menos un día entre el anuncio y el plazo de oposición, la referencia para un consentimiento tácito (§ 308 Nr. 5 BGB).|[2,*] Al menos :count días entre el anuncio y el plazo de oposición, la referencia para un consentimiento tácito (§ 308 Nr. 5 BGB).',
    'admin_deemed_lead_statute' => '{1} Al menos un día entre el anuncio y el plazo de oposición, fijado por ley (:source).|[2,*] Al menos :count días entre el anuncio y el plazo de oposición, fijados por ley (:source).',
    'admin_deemed_lead_statute_months' => '{1} Al menos un mes natural, es decir, al menos :days días, entre el anuncio y el plazo de oposición, fijado por ley (:source).|[2,*] Al menos :count meses naturales, es decir, al menos :days días, entre el anuncio y el plazo de oposición, fijados por ley (:source).',
    'admin_deemed_lead_regime_setting' => '{1} Al menos un día entre el anuncio y el plazo de oposición, según lo ajustado para este régimen.|[2,*] Al menos :count días entre el anuncio y el plazo de oposición, según lo ajustado para este régimen.',
    'admin_deemed_lead_document' => '{1} Al menos un día entre el anuncio y el plazo de oposición, según lo ajustado para este documento.|[2,*] Al menos :count días entre el anuncio y el plazo de oposición, según lo ajustado para este documento.',
    'admin_deemed_lead_none' => 'Para este régimen no rige ningún plazo mínimo.',
    // The minimum's source where a statute sets it, by regime (LegalDocumentPublisher::STATUTORY_FLOORS).
    'admin_deemed_lead_sources' => [
        'psd2_675g' => '§ 675g Abs. 1 BGB',
        'p2b' => 'art. 3, apdo. 2, Reglamento (UE) 2019/1150',
        'eecc' => 'art. 105, apdo. 4, Directiva (UE) 2018/1972',
    ],
    // The regimes of LegalDocumentPublisher::REGIMES, named and explained for the editor's form.
    'admin_regimes' => [
        'bgb_agb' => ['name' => 'Condiciones generales (§§ 305 ss. BGB)', 'description' => 'Condiciones generales de contratación según el derecho alemán, la regla para la mayoría de los contratos.'],
        'psd2_675g' => ['name' => 'Servicios de pago (§ 675g BGB)', 'description' => 'Un contrato marco de servicios de pago. La ley exige al menos dos meses de antelación.'],
        'dcd_327r' => ['name' => 'Productos digitales (§ 327r BGB)', 'description' => 'Cambios en contenidos o servicios digitales para consumidores, anunciados con un plazo razonable.'],
        'gdpr' => ['name' => 'Protección de datos (RGPD)', 'description' => 'Cambios en una política de privacidad. El plazo es un ajuste, no una cifra fijada por ley.'],
        'p2b' => ['name' => 'Plataformas para usuarios profesionales (Reglamento P2B)', 'description' => 'Condiciones de un servicio de intermediación en línea frente a usuarios profesionales, con al menos 15 días de antelación.'],
        'eecc' => ['name' => 'Comunicaciones electrónicas (CECE)', 'description' => 'Contratos de servicios de comunicaciones electrónicas, con al menos un mes de antelación.'],
    ],
    'admin_preview_show' => 'Mostrar la vista previa',
    'admin_deemed_submit' => 'Publicar con plazo de oposición',
    'admin_status_deemed_window_rejected' => 'No publicado — se rechazó el plazo de oposición: :reason',
    'admin_status_deemed_window_incomplete' => 'No publicado — una publicación con plazo de oposición necesita estos campos: :fields',
    'admin_status_deemed_dates_unreadable' => 'No publicado — estas fechas no se pueden leer: :fields. Se espera AAAA-MM-DD.',
    'lead_time_too_short' => 'un cambio sustancial en «:document» necesita al menos :days días entre el anuncio (:announce) y la entrada en vigor (:enforce)',
    'lead_time_too_short_objection' => 'un cambio sustancial en «:document» necesita al menos :days días entre el anuncio (:announce) y el plazo para oponerse (:deadline)',
    'notice_timeline_inverted' => 'el anuncio de «:document» (:announce) es posterior a su entrada en vigor (:enforce); un cambio debe anunciarse antes de entrar en vigor',
    'publish_refused_version_taken_in_another_mode' => 'la versión :version ya está publicada en :language con este texto bajo otro modo de aviso; un modo distinto necesita una versión nueva',
    'publish_refused_binding_document_became_informational' => 'ahora está registrada como página informativa, pero su versión activa :active_version en :language pide la aceptación de las personas; mantén su base jurídica o registra la página con una clave nueva',
    'publish_refused_version_lower_than_active' => 'la versión :version es inferior a la versión activa :active_version en :language; publica en su lugar una versión superior con el texto anterior',
    'publish_refused_mode_differs_across_languages' => 'la versión principal :major ya está activa en :other_language bajo otro modo de aviso, y :language saldría bajo este; todos los idiomas de un mismo cambio necesitan el mismo modo',
    'publish_refused_major_needs_reconsent' => 'la versión :version sube la versión principal en :language, lo que pide a todos aceptar de nuevo el cambio; publícala como nuevo consentimiento activo',
    'publish_refused_gating_mode_keeps_the_major' => 'la versión :version mantiene la versión principal :major en :language, así que un nuevo consentimiento no llegaría a nadie que ya aceptó; publícala como :next',
    'publish_refused_objection_deadline_not_before_effective_date' => 'el plazo de oposición (:deadline) tiene que terminar antes del día en que el cambio entra en vigor (:enforce)',
    'publish_refused_change_class_too_long' => 'la clase de cambio tiene :length caracteres y puede tener como máximo :max',
    'publish_refused_title_is_the_key' => 'no tiene título en :language, así que su clave «:key» quedaría como encabezado de la versión; añade el título en :path',
    'draft_refused_no_translator' => 'esta aplicación no tiene configurada ninguna traducción automática; traduce el texto a mano o pide a un desarrollador que conecte un traductor',
    'draft_refused_too_large' => 'el texto tiene :size KB, y un texto legal puede tener como máximo :limit KB',
    'draft_refused_unparsable' => 'el texto no se pudo leer hasta el final y se habría cortado; la causa habitual es un marcado anidado a mucha profundidad',
    'draft_refused_translation_truncated' => 'la respuesta del traductor se cortó en uno de sus límites, y una traducción que se detiene en mitad de una cláusula no se conserva; divide o acorta el texto y vuelve a intentarlo, o tradúcelo a mano',
    'draft_refused_translation_declined' => 'el traductor ha rechazado este texto; vuelve a intentarlo o tradúcelo a mano',
    // The name of each ledger action, for a screen that shows an entry: ConsentAction::label().
    'actions' => [
        'granted' => 'Consentimiento dado',
        'acknowledged' => 'Leído y aceptado',
        're_accepted' => 'Aceptado de nuevo',
        'withdrawn' => 'Retirado',
        'declined' => 'Rechazado',
        'parental' => 'Consentimiento parental',
        'objected' => 'Objeción presentada',
        'terminated' => 'Rescindido',
        'deemed_accepted' => 'Aceptación tácita',
        'optin_requested' => 'Opt-in solicitado',
        'confirmed' => 'Opt-in confirmado',
    ],
];
