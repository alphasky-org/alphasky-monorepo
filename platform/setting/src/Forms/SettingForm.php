<?php

namespace Alphasky\Setting\Forms;

use Alphasky\Base\Forms\FormAbstract;
use Alphasky\Setting\Models\Setting;
use LogicException;

abstract class SettingForm extends FormAbstract
{
    public function setup(): void
    {
        $this
            ->model(Setting::class)
            ->template('core/setting::forms.form')
            ->setActionButtons(view('core/setting::forms.partials.action', ['form' => $this->getFormOption('id')])->render())
            ->setMethod('PUT');
    }

    protected function setSectionTitle(string $title): static
    {
        $this->setFormOption('section_title', $title);

        return $this;
    }

    protected function setSectionDescription(string $description): static
    {
        $this->setFormOption('section_description', $description);

        return $this;
    }

    /** Resolve plugin-added controls on a fresh form without rendering or submitting it. */
    public function getCatalogFields(): array
    {
        $this->dispatchBeforeRendering();

        return $this->getFields();
    }

    public function getValidatorClass(): string
    {
        return $this->validatorClass ?: throw new LogicException(
            sprintf('Validator class is not defined for %s::class', $this::class)
        );
    }

    public function contentOnly(): static
    {
        $this->template('core/setting::forms.form-content-only');

        return $this;
    }
}
