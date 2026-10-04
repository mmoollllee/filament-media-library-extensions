<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentMediaLibraryExtensions\Filament\Actions;

use Filament\Actions\Action as BaseAction;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use RalphJSmit\Filament\Explore\Data\FileData;
use RalphJSmit\Filament\Explore\Filament\Actions\PreviewAction;
use RalphJSmit\Filament\Explore\Filament\Forms\Components\FilePicker as ExploreFilePicker;
use RalphJSmit\Filament\MediaLibrary\Models\MediaLibraryItem;

/**
 * Preview action for media library files that renders PDFs in an iframe,
 * resolves file URLs through the Spatie URL generator (so private disks with a
 * policy-guarded serve route keep working), and offers previous/next
 * navigation (buttons + arrow keys) between the sibling files of the
 * owning `FilePicker` field.
 */
class MediaPickerPreviewAction extends PreviewAction
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->modalHeading(fn (FileData $file): string => $file->getDisplayName())
            ->extraModalWindowAttributes([
                'x-on:keydown.arrow-left.window.prevent.stop' => "\$el.querySelector('[data-media-picker-nav=previous]')?.click()",
                'x-on:keydown.arrow-right.window.prevent.stop' => "\$el.querySelector('[data-media-picker-nav=next]')?.click()",
            ], merge: true)
            ->schema(function (FileData $file): ?array {
                if ($this->isPdfFile($file)) {
                    $url = $this->resolveDirectFileUrl($file);

                    if (! $url) {
                        return null;
                    }

                    return [
                        View::make('filament-media-library-extensions::pdf-preview')
                            ->viewData([
                                'url' => $url,
                                'title' => $file->getDisplayName(),
                            ]),
                    ];
                }

                $imageGenerator = $file->getImageGenerator();

                if (! $imageGenerator) {
                    return null;
                }

                return [
                    Image::make(
                        url: $imageGenerator->getUrl($file, 848 * 2),
                        alt: $file->getDisplayName(),
                    )
                        ->imageHeight('auto')
                        ->imageWidth('100%'),
                ];
            })
            ->extraModalFooterActions(function (self $action, FileData $file): array {
                $actions = [];

                $directUrl = $this->resolveDirectFileUrl($file);

                if ($directUrl) {
                    $actions[] = BaseAction::make('open_in_new_tab')
                        ->label(__('filament-explore::filament/actions.preview_action.extra_modal_footer_actions.preview.label'))
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url($directUrl, shouldOpenInNewTab: true);
                }

                $actions[] = $action->makeNavigationAction(-1);
                $actions[] = $action->makeNavigationAction(1);

                return $actions;
            })
            ->url(fn (FileData $file): ?string => $this->shouldShowDirectFileLink($file) ? $this->resolveDirectFileUrl($file) : null)
            ->openUrlInNewTab(fn (FileData $file): bool => $this->shouldShowDirectFileLink($file));
    }

    protected function makeNavigationAction(int $offset): BaseAction
    {
        $isPrevious = $offset < 0;

        return BaseAction::make($isPrevious ? 'previous_file' : 'next_file')
            ->label(__($isPrevious
                ? 'filament-media-library-extensions::actions.media_picker_preview.previous_label'
                : 'filament-media-library-extensions::actions.media_picker_preview.next_label'))
            ->icon($isPrevious ? Heroicon::OutlinedChevronLeft : Heroicon::OutlinedChevronRight)
            ->iconPosition($isPrevious ? IconPosition::Before : IconPosition::After)
            ->color('gray')
            ->extraAttributes([
                'data-media-picker-nav' => $isPrevious ? 'previous' : 'next',
            ])
            ->disabled(function (BaseAction $action) use ($offset): bool {
                $parentAction = $action->getParentAction();

                if (! $parentAction instanceof self) {
                    return true;
                }

                return blank($parentAction->resolveSiblingFileKeyByOffset($offset));
            })
            ->action(function (BaseAction $action) use ($offset): void {
                $parentAction = $action->getParentAction();

                if (! $parentAction instanceof self) {
                    return;
                }

                $targetFileKey = $parentAction->resolveSiblingFileKeyByOffset($offset);

                if (blank($targetFileKey)) {
                    return;
                }

                $parentAction->replaceWithFile($targetFileKey);
            });
    }

    /**
     * Swaps this preview for the preview of another file, at the same place in
     * the mounted stack: the modal stays open and only its content changes, so
     * closing it after browsing returns straight to where it was opened from.
     *
     * The navigation action that calls this is mounted on top of the preview
     * itself, so popping the topmost action and mounting the sibling would
     * stack one more preview per step. Neither public API swaps in place:
     * `replaceMountedAction()` empties the whole stack — closing an action
     * whose form holds the picker and discarding its input — and every
     * `unmountAction()` syncs the modals in the browser, which would close the
     * preview and open it again (a blink, and in between the modal below
     * shows). The stack is therefore cut back to the modals
     * below this preview the way `unmountAction()` does it, minus that sync;
     * the sibling then mounts at this preview's index, so the one sync that
     * follows names the modal that is already open.
     */
    protected function replaceWithFile(string $fileKey): void
    {
        $livewire = $this->getLivewire();
        $nestingIndex = $this->getNestingIndex() ?? 0;
        $name = $this->getName();
        $context = $this->getContext();

        (function () use ($nestingIndex): void {
            array_splice($this->mountedActions, $nestingIndex);

            if ($this->cachedMountedActions !== null) {
                array_splice($this->cachedMountedActions, $nestingIndex);
            }

            // Schemas are cached by nesting index: without this, the sibling
            // would be handed the schema of the preview it replaces.
            foreach (array_keys($this->cachedSchemas) as $schemaName) {
                if (
                    str_starts_with($schemaName, 'mountedActionSchema')
                    && ((int) substr($schemaName, strlen('mountedActionSchema'))) >= $nestingIndex
                ) {
                    unset($this->cachedSchemas[$schemaName]);
                }
            }
        })->call($livewire);

        $livewire->mountAction($name, ['fileKey' => $fileKey], $context);
    }

    protected function resolveSiblingFileKeyByOffset(int $offset): ?string
    {
        $file = $this->getFile();

        if (! $file) {
            return null;
        }

        [$previousFileKey, $nextFileKey] = $this->resolveSiblingFileKeys($file);

        return $offset < 0 ? $previousFileKey : $nextFileKey;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function resolveSiblingFileKeys(FileData $file): array
    {
        $fileKeys = $this->resolveCurrentPickerFileKeys();
        $fileKeysCount = count($fileKeys);

        if ($fileKeysCount === 0) {
            return [null, null];
        }

        $currentIndex = array_search($file->getKey(), $fileKeys, true);

        if ($currentIndex === false) {
            return [null, null];
        }

        if ($fileKeysCount < 2) {
            return [null, null];
        }

        $previousIndex = ($currentIndex - 1 + $fileKeysCount) % $fileKeysCount;
        $nextIndex = ($currentIndex + 1) % $fileKeysCount;

        return [
            $fileKeys[$previousIndex] ?? null,
            $fileKeys[$nextIndex] ?? null,
        ];
    }

    /**
     * @return array<string>
     */
    protected function resolveCurrentPickerFileKeys(): array
    {
        $filePicker = $this->resolveOwningFilePicker();

        if (! $filePicker) {
            return [];
        }

        return $filePicker
            ->getFiles()
            ->map(fn (FileData $file): string => $file->getKey())
            ->values()
            ->all();
    }

    protected function resolveOwningFilePicker(): ?ExploreFilePicker
    {
        $component = $this->getSchemaComponent();

        while ($component instanceof SchemaComponent) {
            if ($component instanceof ExploreFilePicker) {
                return $component;
            }

            $component = $component->getContainer()->getParentComponent();
        }

        return null;
    }

    protected function isPdfFile(FileData $file): bool
    {
        return Str::lower($file->getExtension()) === 'pdf' || $file->getMimeType() === 'application/pdf';
    }

    protected function shouldShowDirectFileLink(FileData $file): bool
    {
        return ! $this->isPdfFile($file) && ! $file->getImageGenerator();
    }

    /**
     * URL via the Spatie URL generator: private disks may expose no direct disk
     * URLs — the generator then yields e.g. a policy-guarded serve route,
     * while public disks keep their regular URLs.
     */
    protected function resolveDirectFileUrl(FileData $file): ?string
    {
        $source = $file->getSource();

        if (! $source instanceof MediaLibraryItem) {
            return null;
        }

        return $source->getFirstMedia($source->getMediaLibraryCollectionName())?->getUrl();
    }
}
