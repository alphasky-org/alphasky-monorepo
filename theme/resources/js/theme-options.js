$(() => {
    document.querySelectorAll('.theme-option form').forEach((form) => {
        const groups = [...form.querySelectorAll('[data-option-when]')].map((element) => [
            element,
            JSON.parse(element.dataset.optionWhen || '{}'),
        ])

        const update = () => {
            for (const [element, conditions] of groups) {
                element.hidden = !Object.entries(conditions).every(([name, values]) => {
                    const controls = Array.from(form.elements).filter((input) => input.name === name)
                    const control = controls.find((input) => input.type !== 'hidden')
                    // A different section may own the control. Leave the field editable here.
                    if (!control) return true

                    let value = control.value
                    if (control.type === 'radio') {
                        value = controls.find((input) => input.checked)?.value ?? ''
                    } else if (control.type === 'checkbox' && !control.checked) {
                        value = control.dataset.uncheckedValue ?? '0'
                    }

                    return [values].flat().map(String).includes(value)
                })
            }
        }

        if (groups.length) {
            update()
            form.addEventListener('change', update)
        }
    })

    if ($(document).find('.colorpicker-input').length > 0) {
        $(document).find('.colorpicker-input').colorpicker()
    }

    if ($(document).find('.iconpicker-input').length > 0) {
        $(document).find('.iconpicker-input').iconpicker({
            selected: true,
            hideOnSelect: true,
        })
    }

    $(document).on('submit', '.theme-option form', (event) => {
        event.preventDefault()

        const $form = $(event.currentTarget)
        const $button = $form.find('button[type="submit"]')

        if (typeof tinymce != 'undefined') {
            for (let instance in tinymce.editors) {
                if (tinymce.editors[instance].getContent) {
                    $('#' + instance).html(tinymce.editors[instance].getContent())
                }
            }
        }

        Alphasky.showButtonLoading($button)

        $httpClient
            .make()
            .post($form.prop('action'), new FormData($form[0]))
            .then(({ data }) => {
                Alphasky.showSuccess(data.message)
                $form.removeClass('dirty')
            })
            .finally(() => {
                Alphasky.hideButtonLoading($button)
            })
    })

    $('.theme-option button[data-bs-toggle="pill"]').on('shown.bs.tab', () => {
        Alphasky.initResources()

        if (typeof EditorManagement != 'undefined') {
            window.EDITOR = new EditorManagement().init()
            window.EditorManagement = window.EditorManagement || EditorManagement
        }
    })
})
