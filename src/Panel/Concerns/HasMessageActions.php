<?php

namespace Wirechat\Wirechat\Panel\Concerns;

use Closure;

trait HasMessageActions
{
    protected bool|Closure $deleteMessageActions = true;

    protected bool|Closure $messageReplyAction = true;

    protected bool|Closure $lineBreakOnEnter = false;

    public function deleteMessageActions(bool|Closure $condition = true): static
    {
        $this->deleteMessageActions = $condition;

        return $this;
    }

    public function messageReplyAction(bool|Closure $condition = true): static
    {
        $this->messageReplyAction = $condition;

        return $this;
    }

    /**
     * Let Enter insert a line break and send with the button.
     */
    public function lineBreakOnEnter(bool|Closure $condition = true): static
    {
        $this->lineBreakOnEnter = $condition;

        return $this;
    }

    public function hasDeleteMessageActions(): bool
    {
        return (bool) $this->evaluate($this->deleteMessageActions);
    }

    public function hasMessageReplyAction(): bool
    {
        return (bool) $this->evaluate($this->messageReplyAction);
    }

    public function shouldInsertLineBreakOnEnter(): bool
    {
        return (bool) $this->evaluate($this->lineBreakOnEnter);
    }
}
