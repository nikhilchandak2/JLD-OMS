<?php

namespace Tests;

use App\Services\OrderService;
use App\Services\DispatchService;

class DispatchServiceTest extends DatabaseTestCase
{
    private OrderService $orderService;
    private DispatchService $dispatchService;
    private int $userId;
    private int $companyId;
    private int $partyId;
    private int $productId;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        $this->orderService = new OrderService();
        $this->dispatchService = new DispatchService();
        
        $this->companyId = $this->createCompany();
        $this->partyId = $this->createParty(10000000.0);
        $this->productId = $this->createProduct();
        $this->userId = $this->createUser('dispatch')['id'];
    }
    
    private function createTestOrder(): \App\Models\Order
    {
        return $this->orderService->createOrder([
            'company_id' => $this->companyId,
            'order_date' => '2024-10-01',
            'product_id' => $this->productId,
            'order_qty_trucks' => 50,
            'party_id' => $this->partyId,
            'created_by' => $this->userId,
        ]);
    }

    private function invoiceNo(): string
    {
        return 'INV-' . $this->uniqueSuffix();
    }
    
    public function testCreateDispatch(): void
    {
        $order = $this->createTestOrder();
        
        $dispatchData = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 25,
            'product_rate' => 1200,
            'vehicle_no' => 'TRK-001',
            'remarks' => 'Test dispatch',
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch =         $this->dispatchService->createDispatch($dispatchData);
        
        $this->assertNotNull($dispatch);
        $this->assertEquals($dispatchData['dispatch_qty_trucks'], $dispatch->dispatchQtyTrucks);
        $this->assertEquals($dispatchData['vehicle_no'], $dispatch->vehicleNo);
        $this->assertEquals($dispatchData['remarks'], $dispatch->remarks);
    }

    public function testCannotDispatchWhileDirectorApprovalIsPending(): void
    {
        $order = $this->createTestOrder();
        (new \App\Core\Database())->execute(
            "UPDATE orders SET credit_gate_status = 'pending_director' WHERE id = ?",
            [$order->id]
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('waiting for Director credit approval');
        $this->dispatchService->createDispatch([
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 1,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ]);
    }

    public function testCannotDispatchWithoutBusyInvoice(): void
    {
        $order = $this->createTestOrder();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(DispatchService::INVOICE_REQUIRED);
        $this->dispatchService->createDispatch([
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 1,
            'product_rate' => 1200,
            'dispatched_by' => $this->userId
        ]);
    }

    public function testManualDispatchIsClosed(): void
    {
        $order = $this->createTestOrder();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(DispatchService::INVOICE_REQUIRED);
        $this->dispatchService->createManualDispatch([
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 1,
            'product_rate' => 1200,
            'dispatched_by' => $this->userId
        ]);
    }
    
    public function testCannotDispatchMoreThanOrdered(): void
    {
        $order = $this->createTestOrder(); // 50 trucks
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot dispatch 60 trucks');
        
        $dispatchData = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 60, // More than ordered
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $this->dispatchService->createDispatch($dispatchData);
    }
    
    public function testCannotDispatchMoreThanRemaining(): void
    {
        $order = $this->createTestOrder(); // 50 trucks
        
        // First dispatch
        $dispatchData1 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 30,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $this->dispatchService->createDispatch($dispatchData1);
        
        // Try to dispatch more than remaining (20)
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot dispatch 25 trucks');
        
        $dispatchData2 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-03',
            'dispatch_qty_trucks' => 25, // Only 20 remaining
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $this->dispatchService->createDispatch($dispatchData2);
    }
    
    public function testMultipleDispatchesForSameOrder(): void
    {
        $order = $this->createTestOrder(); // 50 trucks
        
        // First dispatch
        $dispatchData1 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 20,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch1 = $this->dispatchService->createDispatch($dispatchData1);
        $this->assertNotNull($dispatch1);
        
        // Second dispatch
        $dispatchData2 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-03',
            'dispatch_qty_trucks' => 15,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch2 = $this->dispatchService->createDispatch($dispatchData2);
        $this->assertNotNull($dispatch2);
        
        // Third dispatch (completing the order)
        $dispatchData3 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-04',
            'dispatch_qty_trucks' => 15, // Total: 20 + 15 + 15 = 50
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch3 = $this->dispatchService->createDispatch($dispatchData3);
        $this->assertNotNull($dispatch3);
        
        // Verify order is now completed
        $updatedOrder = $this->orderService->getOrderById($order->id);
        $this->assertEquals('completed', $updatedOrder->status);
        $this->assertEquals(50, $updatedOrder->totalDispatched);
    }
    
    public function testUpdateDispatchQuantity(): void
    {
        $order = $this->createTestOrder(); // 50 trucks
        
        $dispatchData = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 25,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch = $this->dispatchService->createDispatch($dispatchData);
        
        // Update dispatch quantity
        $updateData = ['dispatch_qty_trucks' => 30];
        $updatedDispatch = $this->dispatchService->updateDispatch($dispatch->id, $updateData);
        
        $this->assertEquals(30, $updatedDispatch->dispatchQtyTrucks);
    }
    
    public function testCannotUpdateDispatchToExceedOrderQuantity(): void
    {
        $order = $this->createTestOrder(); // 50 trucks
        
        // Create two dispatches
        $dispatchData1 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 25,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch1 = $this->dispatchService->createDispatch($dispatchData1);
        
        $dispatchData2 = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-03',
            'dispatch_qty_trucks' => 20,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $dispatch2 = $this->dispatchService->createDispatch($dispatchData2);
        
        // Try to update first dispatch to exceed total order quantity
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot update dispatch quantity to 35');
        
        $updateData = ['dispatch_qty_trucks' => 35]; // 35 + 20 = 55 > 50
        $this->dispatchService->updateDispatch($dispatch1->id, $updateData);
    }
    
    public function testDispatchValidation(): void
    {
        $order = $this->createTestOrder();
        
        // Test missing dispatch date
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Validation failed');
        
        $dispatchData = [
            'order_id' => $order->id,
            'dispatch_date' => '', // Empty date
            'dispatch_qty_trucks' => 25,
            'product_rate' => 1200,
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $this->dispatchService->createDispatch($dispatchData);
    }
    
    public function testDispatchWithZeroQuantity(): void
    {
        $order = $this->createTestOrder();
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Validation failed');
        
        $dispatchData = [
            'order_id' => $order->id,
            'dispatch_date' => '2024-10-02',
            'dispatch_qty_trucks' => 0, // Zero quantity
            'busy_invoice_no' => $this->invoiceNo(),
            'dispatched_by' => $this->userId
        ];
        
        $this->dispatchService->createDispatch($dispatchData);
    }
}




