<?php

namespace App\Filament\Admin\Resources\ConversationResource\RelationManagers;

use App\Events\ChatMessageSent;
use App\Filament\Admin\Resources\OrderResource;
use App\Models\Message;
use App\Notifications\ChatMessageNotification;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * Inbox admin: riwayat pesan satu percakapan + balasan admin.
 * Tabel di-poll agar pesan baru dari mobile muncul tanpa reload penuh.
 */
class MessagesRelationManager extends RelationManager
{
    protected static string $relationship = 'messages';

    protected static ?string $title = 'Riwayat chat';

    public function mount(): void
    {
        parent::mount();

        $conversation = $this->getOwnerRecord();

        $conversation->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', Auth::id())
            ->update(['read_at' => now()]);

        if ((int) $conversation->admin_unread !== 0) {
            $conversation->update(['admin_unread' => 0]);
        }
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Textarea::make('body')
                ->label('Pesan')
                ->required()
                ->maxLength(2000)
                ->rows(3)
                ->columnSpanFull(),
            Forms\Components\TextInput::make('attachment_url')
                ->label('Lampiran (URL)')
                ->url()
                ->maxLength(255)
                ->columnSpanFull(),
            Forms\Components\Select::make('order_id')
                ->label('Terkait order')
                ->relationship('order', 'order_no')
                ->searchable()
                ->preload()
                ->placeholder('Tidak terkait order'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('sender.name')
                    ->label('Pengirim')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('body')
                    ->label('Pesan')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('order.order_no')
                    ->label('Order')
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\IconColumn::make('read_at')
                    ->label('Dibaca')
                    ->boolean(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Balas')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['sender_id'] = Auth::id();

                        return $data;
                    })
                    ->after(function (Message $record): void {
                        $conversation = $record->conversation;
                        $conversation->update(['last_message_at' => $record->created_at ?? now()]);
                        $conversation->increment('user_unread');

                        $record->loadMissing(['conversation.user', 'order']);
                        broadcast(new ChatMessageSent($record));

                        $record->conversation?->user?->notify(new ChatMessageNotification(
                            $record->body ?: 'Admin mengirim lampiran baru.',
                            $record->order?->order_no,
                            (int) $record->conversation_id,
                        ));
                    }),
            ])
            ->actions(OrderResource::exploreActions())
            ->actionsColumnLabel('Pesanan')
            ->defaultSort('created_at', 'asc')
            ->poll('2s');
    }
}
