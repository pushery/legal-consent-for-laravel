<?php

declare(strict_types=1);

// UI strings for the publishable stubs (settings page + grace-period banner). The three
// legal kinds stay separately labeled ('contracts' / 'acknowledgements' / 'consents'). Informal (tu).
return [
    // The version line of the document-fragment stub. It is not decoration: somebody reading that
    // fragment in a dialog is about to agree to it, and which version they read is the fact a ledger
    // row will later claim. A fragment showing the text and hiding the version would leave that row
    // unverifiable from the only side that matters — the reader's.
    'document_version' => 'Versão :version',
    'document_language' => 'Idioma deste texto: :language',

    'settings_heading' => 'Os teus consentimentos',
    'contracts_heading' => 'Contratos',
    'acknowledgements_heading' => 'Tomado conhecimento',
    'consents_heading' => 'Consentimentos',

    // The sentence under each group's heading, where the WireKit views stand the group in a card.
    'contracts_description' => 'Os termos que aceitaste.',
    'acknowledgements_description' => 'Documentos de que tomaste conhecimento. Isso não é um consentimento.',
    'consents_description' => 'Podes retirar um consentimento a qualquer momento, tão facilmente como o deste.',

    // Empty states. A group with no entries used to render its heading over nothing, and that is
    // not the rare case it looks like: statusFor() reads the `legal_documents` table, which a
    // freshly installed package has nothing in until `legal-consent:publish` runs — so an empty
    // screen is the shipping state every consumer meets first, and three bare headings read as
    // broken rather than as "nothing yet". `nothing_published` covers all three being empty at
    // once, where one sentence says more than three.
    'nothing_published' => 'Ainda não há nada aqui — não foi publicado nenhum texto legal.',
    'nothing_published_title' => 'Ainda não há textos legais',
    'nothing_published_description' => 'Os teus contratos, os documentos de que tomaste conhecimento e os teus consentimentos aparecem aqui assim que forem publicados textos legais.',
    'contracts_empty' => 'Nenhum contrato.',
    'acknowledgements_empty' => 'Nada lido.',
    'consents_empty' => 'Nenhum consentimento.',
    // The double opt-in's middle state. It needs saying because it is the one position the screen
    // cannot show any other way: entered but not yet confirmed looks exactly like never entered,
    // so without this the subject is invited to enter themselves again — and the second request
    // supersedes the first, which stops the confirmation link already in their inbox from working.
    'confirmation_pending' => 'À espera de confirmação — vê a tua caixa de entrada.',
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
    'read_document' => 'Ler :title',
    'review' => 'Rever agora',
    'required_legend' => 'Obrigatório',
    // Accessible name for the banner region (it is a `complementary`/`region` landmark,
    // not a live region — a live region present at page load never announces anyway).
    'banner_label' => 'Avisos legais',
    'banner_label_reconsent' => 'Avisos legais: consentimento necessário',
    'banner_label_info' => 'Avisos legais: para informação',
    'banner_label_deemed' => 'Avisos legais: prazo de oposição',

    // The countdown's expired states — a statement about the subject's position, so each
    // is translated, never left to an English fallback on a legal surface.
    'enforced_now' => 'Em vigor agora',
    'objection_closed' => 'Prazo de oposição encerrado',
    'submit' => 'Aceitar e continuar',
    // Shown beside the submit while the request is in flight; the button itself carries
    // aria-busy, so this is the sighted half of the same state. A screen's status region
    // says it as well once an action has run for a second.
    'working' => 'Um momento…',
    // Read after the name of a link that opens a new tab, as its description. It stands
    // apart from the link, so it is spoken in the language of the page rather than the
    // language of the document the link names.
    'opens_in_new_tab' => 'Abre num novo separador.',
    'all_current' => 'Está tudo em dia — nada a fazer.',
    // The one state a settings screen must not blur: a new major version is waiting, so
    // this is the invitation to do voluntarily what the gate will otherwise compel.
    'action_required' => 'Ação necessária',
    'retired' => 'Já não é oferecido',
    'consent_given' => 'Dado',
    'consent_not_given' => 'Não dado',
    'held_since' => 'desde :date',
    'held_version_since' => 'desde :date (v:version)',

    // Grace-period remaining time (trans_choice): pluralization + effective-today case.
    'days_left' => '{0}Em vigor hoje|{1}Falta :count dia|[2,*]Faltam :count dias',
    'updated_note' => 'Atualizado — não é necessária qualquer ação.',
    'object_review' => 'Ver ou opor-te',

    // The withdraw confirmation. Art. 7(3) sentence 3: withdrawal must be as easy as
    // giving consent — so this asks once, states the consequence, and never nags.
    'withdraw_confirm_title' => 'Retirar o consentimento?',
    'withdraw_confirm_body' => 'O teu consentimento para «:title» será retirado. Produz efeitos imediatos e não afeta a licitude do tratamento anterior.',
    'cancel' => 'Cancelar',
    // The deemed-consent changes on the re-consent form, the page the notice and the banner send the
    // subject to, until they take effect. Objecting and terminating each write an irreversible row,
    // so each asks once.
    'upcoming_changes_heading' => 'Alterações contratuais próximas',
    'object' => 'Opor-se',
    'object_for' => 'Opor-se: :title',
    'terminate' => 'Rescindir gratuitamente',
    'terminate_for' => 'Rescindir gratuitamente: :title',
    'object_confirm_title' => 'Opor-se à alteração?',
    'object_confirm_body' => 'A alteração de «:title» não contará então como a tua aceitação. A tua oposição fica registada com a hora a que a enviares.',
    'object_confirm_every_change' => 'A tua oposição vale para todas as alterações de «:title» às quais ainda te podes opor aqui.',
    'terminate_confirm_title' => 'Rescindir gratuitamente?',
    'terminate_confirm_body' => 'Rescindes gratuitamente o contrato «:title» antes de a alteração produzir efeitos. A tua rescisão fica registada com a hora a que a enviares.',

    // Admin screens (LegalTextManager / LegalTextEditor).
    'admin_heading' => 'Textos legais',
    'admin_grid_label' => 'Estado de cada texto por idioma',
    'admin_policy' => 'Os textos são editados por idioma, revistos por uma pessoa e depois publicados em todos os idiomas ao mesmo tempo. Uma tradução automática nunca pode ser publicada até alguém a rever, e a frase de aceitação é texto fixo — nunca é traduzida automaticamente.',
    'admin_document' => 'Documento',
    'admin_not_written' => 'Por escrever',
    'admin_not_written_short' => 'Sem texto',
    'review_state_draft' => 'Rascunho',
    'review_state_draft_description' => 'Escrito, mas ainda ninguém responde por ele. Um documento que as pessoas aceitam não é publicado enquanto algum dos seus idiomas ainda for um rascunho.',
    'review_state_draft_short' => 'Rascunho',
    'review_state_reviewed' => 'Revisto',
    'review_state_reviewed_description' => 'Uma pessoa leu este idioma e responde por ele. Só fica online quando o documento for publicado.',
    'review_state_reviewed_short' => 'Revisto',
    'blocking_not_draft_backed' => 'este documento não obtém o seu texto do arquivo de rascunhos',
    'blocking_no_draft' => 'ainda não foi escrito nenhum rascunho',
    'blocking_not_reviewed' => 'ainda não foi revisto por uma pessoa',
    'blocking_stale_translation' => 'o texto de origem mudou depois de esta tradução ser revista',
    'blocking_no_change_description' => 'ainda não foi escrita nenhuma descrição da alteração',
    'blocking_incomplete_change_description' => 'falta o título ou o impacto na descrição da alteração',
    'blocking_stale_change_description' => 'o texto legal mudou depois de esta descrição ser escrita',
    'blocking_nothing_to_release' => 'sem alterações desde a última publicação',
    'admin_machine' => 'Rascunho automático',
    'admin_machine_short' => 'Automático',
    'admin_needs_update' => 'Precisa de atualização',
    'admin_needs_update_short' => 'Desatualizado',
    'admin_unpublished' => 'Alterações não publicadas',
    'admin_unpublished_short' => 'Inédito',
    'admin_release_all' => 'Publicar todos os idiomas',
    'admin_release_confirm_title' => 'Publicar todos os idiomas?',
    'admin_release_confirm_body' => 'Todos os idiomas deste texto são publicados juntos como uma versão. Isto não pode ser revertido — uma alteração é uma versão nova e superior.',
    'admin_release_leaves_out' => '{1} Esta publicação deixa de fora :languages. Esse idioma mantém a versão já publicada, se houver, até que a sua própria tradução seja publicada.|[2,*] Esta publicação deixa de fora :languages. Esses idiomas mantêm a versão já publicada, se houver, até que a sua própria tradução seja publicada.',
    'admin_release_headings' => 'Títulos: :headings',
    'admin_stale' => 'O texto de origem mudou depois de esta tradução ser revista — revê-a de novo antes de publicar.',
    'admin_stale_unconfirmed' => 'Esta tradução nunca foi confirmada face ao texto de origem — revê-a antes de publicar.',
    'admin_save' => 'Guardar',
    'admin_translate' => 'Traduzir de :locale',
    'admin_translate_running' => 'Tradução em curso…',
    'admin_mark_reviewed' => 'Marcar como revisto',
    'admin_review_state' => 'Estado de revisão:',
    'admin_discard' => 'Descartar rascunho',
    'admin_discard_confirm_title' => 'Descartar o rascunho?',
    'admin_discard_confirm_body' => 'O rascunho de :locale será eliminado. As versões publicadas mantêm-se.',
    'admin_status_draft_discarded' => 'O rascunho foi descartado.',
    'admin_status_source_not_discarded' => 'O rascunho de origem não pode ser descartado — cada tradução mede nele a sua atualidade.',
    'admin_status_no_draft_to_discard' => 'Não existe rascunho para este idioma.',
    'admin_preview' => 'Pré-visualização',
    'granted_confirmation' => 'Consentimento dado. Podes retirá-lo quando quiseres.',
    'withdrawn_confirmation' => 'Consentimento retirado. Produz efeito de imediato.',
    'objected_confirmation' => 'Oposição registada, com a hora a que a enviaste.',
    'terminated_confirmation' => 'Rescisão registada, com a hora a que a enviaste.',
    // The refusal a subject can actually reach — a stale page, a hand-built post or a custom
    // stub asking to withdraw something that was never a consent. It states the position
    // without the document key or the internal type: those are the operator's business, and
    // they go to the log.
    'not_withdrawable' => 'Este documento não pode ser retirado — só podes retirar um consentimento que deste voluntariamente.',

    // Re-consent submit confirmation + plain admin-stub labels (announced / localized).
    'reconsent_recorded' => 'Obrigado — o teu consentimento foi registado.',
    'reconsent_changed' => 'Este documento mudou desde que abriste esta página. Revê a versão atual antes de consentires.',
    'reconsent_none_selected' => 'Marca cada item que aceitas antes de continuar.',
    'reconsent_box_unticked' => 'Ainda não marcada.',
    'admin_body_label' => 'Texto (HTML higienizado)',
    'admin_preview_label' => 'Pré-visualização do texto publicado',
    'admin_edit_for_state' => 'Editar :key (:locale) — :state',
    'admin_cell_name' => ':shown — :name',
    'admin_status_saved' => 'Guardado. É necessária uma revisão antes de este texto poder ser publicado.',
    'admin_status_not_saved' => 'Não guardado — :reason',
    'admin_status_source_not_translated' => 'O idioma de origem é redigido, não traduzido.',
    'admin_status_no_source' => 'Escreve primeiro o texto de origem — não há nada a partir do qual traduzir.',
    // The status a queued translation reports. It names where the result will appear rather than
    // asking the reader to do anything, because there is nothing for them to do: the page polls
    // while the job runs and stops when it stops.
    'admin_status_translation_queued' => 'A tradução está em curso. Aparecerá aqui assim que terminar.',
    'admin_status_translation_running' => 'Já está em curso uma tradução deste rascunho. O resultado aparecerá aqui assim que terminar.',

    'admin_status_machine_translated' => 'Traduzido automaticamente. Uma pessoa tem de o rever antes de poder ser publicado.',
    'admin_status_translation_failed' => 'A tradução não chegou ao fim. O rascunho está inalterado e podes tentar novamente.',

    /** The button that closes the document dialog on a consent form. */
    'dialog_close' => 'Fechar',
    /** The link in the document dialog that opens the same text as its own page, in a new tab. */
    'dialog_open_page' => 'Abrir como página',
    'dialog_loading' => 'A carregar o texto …',
    'dialog_failed' => 'Não foi possível carregar o texto.',
    'admin_status_reviewed' => 'Marcado como revisto. Este texto já pode ser publicado.',
    'admin_status_no_draft_to_review' => 'Não existe rascunho para este idioma, por isso não há nada para marcar como revisto.',
    'admin_status_changed_before_review' => 'O texto foi alterado depois de ser mostrado aqui, por isso não foi marcado como revisto. Volta a carregá-lo e revê a versão atual.',
    'admin_status_release_blocked' => '«:key» não foi publicado: :reasons',
    'admin_status_released' => '«:key» publicado em :count idioma(s) — afeta :affects pessoa(s).',
    'admin_status_released_uncounted' => '«:key» publicado em :count idioma(s). O tempo previsto não bastou para contar as pessoas afetadas.',
    'admin_status_wording_changed' => 'A frase de aceitação mudou em :languages, e cada consentimento dado a partir de agora regista a nova.',
    'admin_save_and_release' => 'Guardar e publicar',
    'admin_release_dialog_title' => 'Publicar «:document»',
    'admin_release_dialog_mode' => 'Como é publicado',
    'admin_release_dialog_languages' => 'Línguas',
    'admin_release_dialog_left_out' => 'Ficam de fora',
    'admin_release_dialog_version' => 'Versão',
    'admin_release_dialog_dates' => 'Datas',
    'admin_release_dialog_regime' => 'Regime jurídico',
    'admin_release_dialog_heading' => 'Título',
    'admin_release_dialog_sentence' => 'Frase de aceitação',
    'admin_release_dialog_generic_sentence' => 'A frase geral, porque este documento não tem uma própria. Dê-lhe uma em lang/vendor/legal-consent/:locale/wording.php.',
    'admin_release_dialog_window' => 'anúncio :announce, prazo de oposição :deadline, em vigor a partir de :enforce',
    'admin_release_dialog_now' => 'em vigor de imediato',
    'admin_release_dialog_reviewer' => 'Ao confirmar, aprova também :language como revisto por si.',
    'admin_release_dialog_confirm' => 'Confirmar e publicar',
    'admin_status_release_dialog_open' => 'Guardado. Verifique o que a publicação faz e confirme-a.',
    'admin_status_mode_not_offered' => 'Este documento não pode ser publicado assim.',
    // The modes "save and publish" offers, by NoticeMode value: a label and its consequence.
    'admin_release_modes' => [
        'active_reconsent' => ['label' => 'Pedir a todos que o aceitem de novo', 'consequence' => 'Todos têm de aceitar a nova versão antes de continuar. Torna-se uma nova versão principal.'],
        'deemed_consent' => ['label' => 'Com prazo de oposição', 'consequence' => 'Todos recebem um aviso e podem opor-se até ao prazo de oposição; quem fica calado aceita. Aplicam-se as datas do formulário com prazo de oposição.'],
        'info_push' => ['label' => 'Anunciá-lo', 'consequence' => 'Todos recebem um aviso, e ninguém tem de aceitar nada.'],
        'silent_editorial' => ['label' => 'Sem aviso, como alteração de redação', 'consequence' => 'Ninguém nota nada: uma alteração de redação sem aviso e sem aceitação, como uma gralha.'],
    ],
    'admin_translation_heading' => 'Adicionar :language',
    'admin_translation_explainer' => 'Não altera nada no contrato e apenas acrescenta a língua: :language recebe a versão :version, que já se aplica nas outras línguas. Ninguém tem de a aceitar de novo.',
    'admin_translation_submit' => 'Publicar a língua',
    'admin_status_translation_published' => ':language está publicado, na versão :version. Nada muda no contrato.',
    'admin_status_translation_not_offered' => 'Esta língua não pode ser acrescentada sozinha: já está publicada, nenhuma outra língua tem uma versão em vigor que o permita, ou a fonte já traz uma versão nova. Publique-a com a próxima alteração.',
    'admin_first_publication_heading' => 'Publicar pela primeira vez',
    // By the mode a first publication takes, DocumentType::materialChangeMode().
    'admin_first_publication_explainer' => [
        'active_reconsent' => 'Este texto nunca foi publicado. Aplica-se a partir de agora, e cada pessoa aceita-o pela primeira vez na próxima visita. Não há prazo, porque ainda não há nada a que alguém se possa opor.',
        'info_push' => 'Este texto nunca foi publicado. Aplica-se a partir de agora e é anunciado a todas as pessoas a quem diz respeito. Não há prazo, porque ainda não há nada a que alguém se possa opor.',
        'silent_editorial' => 'Este texto nunca foi publicado. Aplica-se a partir de agora e sai sem aviso: ninguém tem de o aceitar, e ninguém recebe um aviso.',
        'deemed_consent' => 'Este texto nunca foi publicado. Aplica-se a partir de agora. Não há prazo, porque ainda não há nada a que alguém se possa opor.',
    ],
    'admin_first_publication_submit' => 'Publicar agora',
    'admin_status_already_published' => 'Este texto já está publicado. Publique uma alteração com o formulário abaixo.',
    'admin_deemed_heading' => 'Publicar com prazo de oposição',
    'admin_deemed_explainer' => 'Uma alteração com consentimento tácito vincula se o prazo de oposição terminar sem oposição. O prazo tem de respeitar pelo menos o pré-aviso legal.',
    'admin_deemed_announce' => 'Anunciar a',
    'admin_deemed_deadline' => 'Prazo de oposição',
    'admin_deemed_enforce' => 'Em vigor a partir de',
    'admin_deemed_regime' => 'Regime jurídico',
    'admin_deemed_regime_none' => 'Não classificada',
    'admin_deemed_change_class' => 'Classe de alteração (opcional)',
    'admin_deemed_change_class_hint' => 'Uma etiqueta própria para encontrar esta alteração mais tarde, por exemplo numa auditoria. A linha de comandos aceita a mesma etiqueta. Pode deixar o campo vazio.',
    'admin_deemed_offers_termination' => 'Concede um direito de rescisão gratuito',
    'admin_deemed_keeps_unmodified' => 'Mantém disponível a versão não alterada',
    'admin_deemed_offers_termination_hint' => 'Necessário quando a lei concede um direito de rescisão gratuito perante uma alteração destas, por exemplo em serviços de pagamento (§ 675g Abs. 2 BGB), produtos digitais (§ 327r Abs. 3 BGB) ou plataformas para utilizadores profissionais (art. 3.º, n.º 2, Regulamento (UE) 2019/1150).',
    'admin_deemed_keeps_unmodified_hint' => 'Quem se opõe mantém a versão que já tem. Se assim um produto digital para consumidores continuar utilizável sem alterações nem custos adicionais, deixa de haver direito de rescisão (§ 327r Abs. 4 BGB).',
    'admin_deemed_lead_mode' => '{1} Pelo menos um dia entre o anúncio e o prazo de oposição, a referência para um consentimento tácito (§ 308 Nr. 5 BGB).|[2,*] Pelo menos :count dias entre o anúncio e o prazo de oposição, a referência para um consentimento tácito (§ 308 Nr. 5 BGB).',
    'admin_deemed_lead_statute' => '{1} Pelo menos um dia entre o anúncio e o prazo de oposição, fixado por lei (:source).|[2,*] Pelo menos :count dias entre o anúncio e o prazo de oposição, fixados por lei (:source).',
    'admin_deemed_lead_statute_months' => '{1} Pelo menos um mês de calendário, ou seja, pelo menos :days dias, entre o anúncio e o prazo de oposição, fixado por lei (:source).|[2,*] Pelo menos :count meses de calendário, ou seja, pelo menos :days dias, entre o anúncio e o prazo de oposição, fixados por lei (:source).',
    'admin_deemed_lead_regime_setting' => '{1} Pelo menos um dia entre o anúncio e o prazo de oposição, como definido para este regime.|[2,*] Pelo menos :count dias entre o anúncio e o prazo de oposição, como definido para este regime.',
    'admin_deemed_lead_document' => '{1} Pelo menos um dia entre o anúncio e o prazo de oposição, como definido para este documento.|[2,*] Pelo menos :count dias entre o anúncio e o prazo de oposição, como definido para este documento.',
    'admin_deemed_lead_none' => 'Para este regime não se aplica nenhum prazo mínimo.',
    // The minimum's source where a statute sets it, by regime (LegalDocumentPublisher::STATUTORY_FLOORS).
    'admin_deemed_lead_sources' => [
        'psd2_675g' => '§ 675g Abs. 1 BGB',
        'p2b' => 'art. 3.º, n.º 2, Regulamento (UE) 2019/1150',
        'eecc' => 'art. 105.º, n.º 4, Diretiva (UE) 2018/1972',
    ],
    // The regimes of LegalDocumentPublisher::REGIMES, named and explained for the editor's form.
    'admin_regimes' => [
        'bgb_agb' => ['name' => 'Condições gerais (§§ 305 e segs. BGB)', 'description' => 'Condições gerais segundo o direito alemão, a regra para a maioria dos contratos.'],
        'psd2_675g' => ['name' => 'Serviços de pagamento (§ 675g BGB)', 'description' => 'Um contrato-quadro de serviços de pagamento. A lei exige pelo menos dois meses de antecedência.'],
        'dcd_327r' => ['name' => 'Produtos digitais (§ 327r BGB)', 'description' => 'Alterações a conteúdos ou serviços digitais para consumidores, anunciadas com um prazo razoável.'],
        'gdpr' => ['name' => 'Proteção de dados (RGPD)', 'description' => 'Alterações a uma política de privacidade. O prazo é uma definição, não um número fixado por lei.'],
        'p2b' => ['name' => 'Plataformas para utilizadores profissionais (Regulamento P2B)', 'description' => 'Condições de um serviço de intermediação em linha perante utilizadores profissionais, com pelo menos 15 dias de antecedência.'],
        'eecc' => ['name' => 'Comunicações eletrónicas (CECE)', 'description' => 'Contratos de serviços de comunicações eletrónicas, com pelo menos um mês de antecedência.'],
    ],
    'admin_preview_show' => 'Mostrar a pré-visualização',
    'admin_deemed_submit' => 'Publicar com prazo de oposição',
    'admin_status_deemed_window_rejected' => 'Não publicado — o prazo de oposição foi recusado: :reason',
    'admin_status_deemed_window_incomplete' => 'Não publicado — uma publicação com prazo de oposição precisa destes campos: :fields',
    'admin_status_deemed_dates_unreadable' => 'Não publicado — estas datas não podem ser lidas: :fields. Formato esperado: AAAA-MM-DD.',
    'lead_time_too_short' => 'uma alteração substancial em «:document» exige pelo menos :days dias entre o anúncio (:announce) e a entrada em vigor (:enforce)',
    'lead_time_too_short_objection' => 'uma alteração substancial em «:document» exige pelo menos :days dias entre o anúncio (:announce) e o prazo para oposição (:deadline)',
    'notice_timeline_inverted' => 'o anúncio de «:document» (:announce) é posterior à sua entrada em vigor (:enforce); uma alteração tem de ser anunciada antes de entrar em vigor',
    'publish_refused_version_taken_in_another_mode' => 'a versão :version já está publicada em :language com este texto noutro modo de aviso; um modo diferente precisa de uma nova versão',
    'publish_refused_binding_document_became_informational' => 'está agora registada como página informativa, mas a sua versão ativa :active_version em :language pede a aceitação das pessoas; mantenha a base jurídica ou registe a página com uma nova chave',
    'publish_refused_version_lower_than_active' => 'a versão :version é inferior à versão ativa :active_version em :language; publique antes uma versão superior com o texto anterior',
    'publish_refused_mode_differs_across_languages' => 'a versão principal :major já está ativa em :other_language noutro modo de aviso, e :language sairia neste; todas as línguas de uma mesma alteração precisam do mesmo modo',
    'publish_refused_major_needs_reconsent' => 'a versão :version sobe a versão principal em :language, o que pede a todos que aceitem de novo a alteração; publique-a como novo consentimento ativo',
    'publish_refused_gating_mode_keeps_the_major' => 'a versão :version mantém a versão principal :major em :language, pelo que um novo consentimento não chegaria a ninguém que já aceitou; publique-a como :next',
    'publish_refused_objection_deadline_not_before_effective_date' => 'o prazo de oposição (:deadline) tem de terminar antes do dia em que a alteração entra em vigor (:enforce)',
    'publish_refused_change_class_too_long' => 'a classe de alteração tem :length caracteres e pode ter no máximo :max',
    'publish_refused_title_is_the_key' => 'não tem título em :language, por isso a sua chave «:key» ficaria como título da versão; acrescente o título em :path',
    'draft_refused_no_translator' => 'esta aplicação não tem nenhuma tradução automática configurada; traduz o texto à mão ou pede a um programador que ligue um tradutor',
    'draft_refused_too_large' => 'o texto tem :size KB, e um texto jurídico pode ter no máximo :limit KB',
    'draft_refused_unparsable' => 'não foi possível ler o texto até ao fim, e teria sido cortado; a causa habitual é uma marcação aninhada a grande profundidade',
    'draft_refused_translation_truncated' => 'a resposta do tradutor foi cortada num dos seus limites, e uma tradução que para a meio de uma cláusula não é guardada; divide ou encurta o texto e tenta de novo, ou traduz-o à mão',
    'draft_refused_translation_declined' => 'o tradutor recusou este texto; tenta de novo ou traduz-o à mão',
    // The name of each ledger action, for a screen that shows an entry: ConsentAction::label().
    'actions' => [
        'granted' => 'Consentimento dado',
        'acknowledged' => 'Tomou conhecimento',
        're_accepted' => 'Aceite de novo',
        'withdrawn' => 'Retirado',
        'declined' => 'Recusado',
        'parental' => 'Consentimento parental',
        'objected' => 'Oposição apresentada',
        'terminated' => 'Rescindido',
        'deemed_accepted' => 'Aceitação tácita',
        'optin_requested' => 'Opt-in pedido',
        'confirmed' => 'Opt-in confirmado',
    ],
];
